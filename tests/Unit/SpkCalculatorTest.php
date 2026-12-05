<?php

namespace Tests\Unit;

use App\Services\SpkCalculatorService;
use Tests\TestCase;

class SpkCalculatorTest extends TestCase
{
    private SpkCalculatorService $calculator;

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $referenceCases;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calculator = new SpkCalculatorService;
        $fixturePath = base_path('tests/Fixtures/test_cases_reference.json');
        $this->referenceCases = json_decode((string) file_get_contents($fixturePath), true);
    }

    public function test_random_forest_weights_sum_to_one(): void
    {
        $weights = $this->calculator->getWeights();

        $this->assertCount(7, $weights);
        $this->assertEqualsWithDelta(1.0, array_sum($weights), 1e-12);
    }

    public function test_kasus_sistem_matches_reference_wp_scores_and_ranks_within_tolerance(): void
    {
        $kasusSistem = collect($this->referenceCases)->firstWhere('kasus', 'Kasus_Sistem');
        $this->assertNotNull($kasusSistem);

        $result = $this->calculator->calculate($kasusSistem['input']);

        $this->assertSame($kasusSistem['rekomendasi_utama_wp'], $result['primary_recommendation']['label']);

        $byLabel = collect($result['all_crops'])->keyBy('label');

        foreach ($kasusSistem['top5_wp'] as $expected) {
            $actual = $byLabel->get($expected['Tanaman']);
            $this->assertNotNull($actual);
            $this->assertSame($expected['Kode'], $actual['kode']);
            $this->assertSame($expected['Rank_WP'], $actual['Rank_WP']);
            $this->assertEqualsWithDelta($expected['lnP'], $actual['lnP'], 1e-6);
            $this->assertEqualsWithDelta($expected['P_WP'], $actual['P_WP'], 1e-6);

            $sumContrib = array_sum(array_column($actual['criteria'], 'wp_contribution'));
            $this->assertEqualsWithDelta($actual['lnP'], $sumContrib, 1e-12);
        }
    }

    public function test_kasus_sistem_all_22_crops_match_csv_wp_reference_within_tolerance(): void
    {
        $kasusSistem = collect($this->referenceCases)->firstWhere('kasus', 'Kasus_Sistem');
        $result = $this->calculator->calculate($kasusSistem['input']);
        $byLabel = collect($result['all_crops'])->keyBy('label');

        $csvRows = array_map('str_getcsv', file(base_path('research/hasil_model_perbandingan.csv')));
        $header = array_shift($csvRows);

        $checked = 0;
        foreach ($csvRows as $row) {
            $assoc = array_combine($header, $row);
            if ($assoc['Kasus'] !== 'Kasus_Sistem') {
                continue;
            }

            $actual = $byLabel->get($assoc['Tanaman']);
            $this->assertNotNull($actual);
            $this->assertSame($assoc['Kode'], $actual['kode']);
            $this->assertSame((int) $assoc['Rank_WP'], $actual['Rank_WP']);
            $this->assertEqualsWithDelta((float) $assoc['lnP'], $actual['lnP'], 1e-6);
            $this->assertEqualsWithDelta((float) $assoc['P_WP'], $actual['P_WP'], 1e-6);
            $checked++;
        }

        $this->assertSame(22, $checked);
    }

    public function test_all_reference_cases_match_primary_wp_recommendation(): void
    {
        foreach ($this->referenceCases as $case) {
            $result = $this->calculator->calculate($case['input']);

            $this->assertSame(
                $case['rekomendasi_utama_wp'],
                $result['primary_recommendation']['label'],
                "Primary WP mismatch on {$case['kasus']}"
            );
            $this->assertSame(1, $result['primary_recommendation']['Rank_WP']);
        }
    }

    public function test_extreme_out_of_range_k_300_produces_valid_non_nan_wp_scores_and_warning(): void
    {
        $result = $this->calculator->calculate([
            'N' => 90,
            'P' => 42,
            'K' => 300,
            'temperature' => 28.07857142857143,
            'humidity' => 77.0,
            'ph' => 6.5,
            'rainfall' => 158.4,
        ]);

        $this->assertNotEmpty($result['range_warnings']);
        $this->assertSame('K', $result['range_warnings'][0]['feature']);
        $this->assertCount(22, $result['all_crops']);

        foreach ($result['all_crops'] as $crop) {
            $this->assertFalse(is_nan($crop['lnP']));
            $this->assertFalse(is_nan($crop['P_WP']));
            $this->assertGreaterThan(0.0, $crop['P_WP']);
            $this->assertLessThanOrEqual(1.0, $crop['P_WP']);
        }
    }

    public function test_wp_list_is_sorted_descending_by_ln_p_and_p_wp(): void
    {
        $kasus3 = collect($this->referenceCases)->firstWhere('kasus', 'Kasus_3');
        $result = $this->calculator->calculate($kasus3['input']);

        $this->assertCount(22, $result['all_crops']);
        $this->assertCount(5, $result['top5_wp']);

        $prevLnP = INF;
        $prevPWp = INF;
        foreach ($result['all_crops'] as $idx => $crop) {
            $this->assertSame($idx + 1, $crop['Rank_WP']);
            $this->assertLessThanOrEqual($prevLnP, $crop['lnP']);
            $this->assertLessThanOrEqual($prevPWp, $crop['P_WP']);
            $prevLnP = $crop['lnP'];
            $prevPWp = $crop['P_WP'];
        }
    }
}
