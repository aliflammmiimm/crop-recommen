<?php

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

class SpkCalculatorService
{
    public const FEATURE_META = [
        'N' => ['label' => 'Nitrogen (N)', 'unit' => 'mg/kg'],
        'P' => ['label' => 'Fosfor (P)', 'unit' => 'mg/kg'],
        'K' => ['label' => 'Kalium (K)', 'unit' => 'mg/kg'],
        'temperature' => ['label' => 'Suhu (14h)', 'unit' => '°C'],
        'humidity' => ['label' => 'Kelembapan (14h)', 'unit' => '%'],
        'ph' => ['label' => 'pH Tanah', 'unit' => ''],
        'rainfall' => ['label' => 'Curah Hujan (30h)', 'unit' => 'mm'],
    ];

    /**
     * @var array<string, mixed>
     */
    private array $params;

    public function __construct(?string $modelParamsPath = null)
    {
        $path = $modelParamsPath ?? storage_path('app/spk/model_params.json');

        if (! file_exists($path)) {
            throw new RuntimeException("Model parameter file not found at: {$path}");
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded) || ! isset($decoded['features'], $decoded['weights'], $decoded['crops'], $decoded['metadata'])) {
            throw new RuntimeException('Invalid model_params.json structure.');
        }

        $this->params = $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    public function getModelParams(): array
    {
        return $this->params;
    }

    /**
     * @return array<string, float>
     */
    public function getWeights(): array
    {
        return array_map(static fn ($v): float => (float) $v, $this->params['weights']);
    }

    /**
     * @return array<string, array{min: float, max: float}>
     */
    public function getDatasetRanges(): array
    {
        return $this->params['dataset_ranges'] ?? [];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getCrops(): array
    {
        return $this->params['crops'];
    }

    /**
     * Check whether any valid input value falls outside dataset_ranges.
     *
     * @param  array<string, float|int|string>  $input
     * @return array<int, array{feature: string, label: string, value: float, min: float, max: float, message: string}>
     */
    public function checkRangeWarnings(array $input): array
    {
        $warnings = [];
        $ranges = $this->getDatasetRanges();

        foreach ($this->params['features'] as $feature) {
            if (! isset($input[$feature], $ranges[$feature])) {
                continue;
            }

            $value = (float) $input[$feature];
            $min = (float) $ranges[$feature]['min'];
            $max = (float) $ranges[$feature]['max'];

            if ($value < $min || $value > $max) {
                $label = self::FEATURE_META[$feature]['label'] ?? $feature;
                $unit = self::FEATURE_META[$feature]['unit'] ?? '';
                $unitSuffix = $unit !== '' ? " {$unit}" : '';
                $minFormatted = number_format($min, 2, ',', '.');
                $maxFormatted = number_format($max, 2, ',', '.');
                $valFormatted = number_format($value, 2, ',', '.');

                $warnings[] = [
                    'feature' => $feature,
                    'label' => $label,
                    'value' => $value,
                    'min' => $min,
                    'max' => $max,
                    'message' => "{$label} ({$valFormatted}{$unitSuffix}) berada di luar rentang dataset ({$minFormatted} – {$maxFormatted}{$unitSuffix}). Perhitungan tetap dilanjutkan dengan pengaman numerik.",
                ];
            }
        }

        return $warnings;
    }

    /**
     * Compute Gaussian suitability and Weighted Product (WP) scores and rankings for all 22 crops.
     *
     * @param  array<string, float|int|string>  $input
     * @return array<string, mixed>
     */
    public function calculate(array $input): array
    {
        $features = $this->params['features'];
        $normalizedInput = [];

        foreach ($features as $feature) {
            if (! array_key_exists($feature, $input) || ! is_numeric($input[$feature])) {
                throw new InvalidArgumentException("Missing or non-numeric input feature: {$feature}");
            }
            $normalizedInput[$feature] = (float) $input[$feature];
        }

        $weights = $this->getWeights();
        $crops = $this->params['crops'];
        $eps = (float) ($this->params['metadata']['eps'] ?? 1e-9);
        $sigmaAdd = (float) ($this->params['metadata']['sigma_add'] ?? 1e-6);

        // 1. Gaussian suitability S_ij = exp(-0.5 * ((x_j - mu_ij) / sd_ij)^2)
        //    and Weighted Product ln P_i = sum_j w_j * ln(S_ij + eps), P_i = exp(ln P_i).
        $rawResults = [];
        foreach ($crops as $idx => $crop) {
            $lnP = 0.0;
            $criteriaDetails = [];

            foreach ($features as $feature) {
                $mu = (float) $crop['mu'][$feature];
                $sd = (float) $crop['sd'][$feature];
                if ($sd <= 0.0) {
                    $sd = $sigmaAdd;
                }

                $z = ($normalizedInput[$feature] - $mu) / $sd;
                $sVal = exp(-0.5 * $z * $z);
                $wpContribution = $weights[$feature] * log($sVal + $eps);
                $lnP += $wpContribution;

                $meta = self::FEATURE_META[$feature] ?? ['label' => $feature, 'unit' => ''];
                $criteriaDetails[$feature] = [
                    'feature' => $feature,
                    'label' => $meta['label'],
                    'unit' => $meta['unit'],
                    'input' => $normalizedInput[$feature],
                    'mu' => $mu,
                    'sd' => $sd,
                    'weight' => $weights[$feature],
                    'suitability' => $sVal,
                    'wp_contribution' => $wpContribution,
                ];
            }

            $pWp = exp($lnP);
            $label = (string) $crop['label'];
            $relativeImagePath = "images/crops/{$label}.jpg";
            $hasPhoto = file_exists(public_path($relativeImagePath));

            $rawResults[$idx] = [
                'kode' => (string) $crop['kode'],
                'label' => $label,
                'nama_id' => (string) $crop['nama_id'],
                'image_path' => $relativeImagePath,
                'image_url' => $hasPhoto ? "/{$relativeImagePath}" : '/images/crops/fallback.svg',
                'has_photo' => $hasPhoto,
                'lnP' => $lnP,
                'P_WP' => $pWp,
                'criteria' => $criteriaDetails,
            ];
        }

        // 2. Assign competition ranks: r = 1 + count(lnP_k > lnP_i)
        $nCrops = count($rawResults);
        for ($i = 0; $i < $nCrops; $i++) {
            $rankWp = 1;
            for ($k = 0; $k < $nCrops; $k++) {
                if ($rawResults[$k]['lnP'] > $rawResults[$i]['lnP']) {
                    $rankWp++;
                }
            }
            $rawResults[$i]['Rank_WP'] = $rankWp;
        }

        // 3. Sort descending by Weighted Product (lnP)
        $allByWp = $rawResults;
        usort($allByWp, static function (array $a, array $b): int {
            return [$a['Rank_WP'], -$a['lnP'], $a['kode']] <=> [$b['Rank_WP'], -$b['lnP'], $b['kode']];
        });

        return [
            'input' => $normalizedInput,
            'weather' => [
                'temperature' => $normalizedInput['temperature'],
                'humidity' => $normalizedInput['humidity'],
                'rainfall' => $normalizedInput['rainfall'],
            ],
            'weights' => $weights,
            'dataset_ranges' => $this->getDatasetRanges(),
            'range_warnings' => $this->checkRangeWarnings($normalizedInput),
            'primary_recommendation' => $allByWp[0],
            'top5_wp' => array_slice($allByWp, 0, 5),
            'all_crops' => $allByWp,
        ];
    }
}
