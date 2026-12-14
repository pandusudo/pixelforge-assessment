<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\FinanceReport;
use App\Services\Admin\GenerationReport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceExportController
{
    public function __invoke(Request $request, GenerationReport $report, FinanceReport $finance): StreamedResponse
    {
        $now = now('UTC')->toImmutable();
        $days = $report->days($request->query('period')) ?? 30;
        $daily = $finance->daily($now, $days);

        return response()->streamDownload(function () use ($daily, $report): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new \RuntimeException('Could not open finance CSV output.');
            }

            fputcsv($output, [
                'Date (UTC)', 'Recorded Pixelforge cost (USD)', 'Credits used (USD)',
                'Simulated margin (USD)', 'Demo top-ups (USD)', 'Generations with missing cost',
            ], escape: '');

            foreach ($daily as $day) {
                fputcsv($output, [
                    $day['date'],
                    $report->usd($day['providerCost']),
                    $report->usd($day['creditsUsed']),
                    $report->usd($day['creditsUsed'] - $day['providerCost']),
                    $report->usd($day['demoTopUps']),
                    $day['missingCost'],
                ], escape: '');
            }

            fclose($output);
        }, 'finance-'.$now->toDateString().'-'.$days.'d.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
