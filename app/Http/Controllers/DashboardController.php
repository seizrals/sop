<?php

namespace App\Http\Controllers;

use App\Models\SopDocument;
use App\Models\Team;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $documents = SopDocument::query()
            ->with(['team', 'activity'])
            ->get([
                'id',
                'team_id',
                'team_activity_id',
                'root_document_id',
                'status',
                'title',
                'signed_file_path',
                'revision_number',
                'created_at',
                'updated_at',
            ]);

        // Kelompokkan dokumen per keluarga SOP (riwayat revisi dihitung 1).
        $families = $documents->groupBy(
            fn (SopDocument $document) => $document->root_document_id ?: $document->id
        );

        $teamMonitoring = Team::orderBy('display_name')->get()->map(function (Team $team) use ($families) {
            $teamFamilies = $families->filter(
                fn ($family) => (int) optional($family->first())->team_id === (int) $team->id
            );

            $pendingItems = collect();
            $done = 0;

            foreach ($teamFamilies as $family) {
                // Keluarga sudah selesai bila sudah ada versi final yang disahkan.
                $signed = $family->first(
                    fn (SopDocument $document) => $document->status === 'final' && filled($document->signed_file_path)
                );

                if ($signed) {
                    $done++;
                    continue;
                }

                $final = $family->first(fn (SopDocument $document) => $document->status === 'final');

                // Wakil keluarga: dokumen final (belum disahkan) atau versi terbaru (belum difinalkan).
                $representative = $final ?: $family->sortByDesc(
                    fn (SopDocument $document) => [
                        (int) $document->revision_number,
                        optional($document->updated_at)->timestamp ?? 0,
                        $document->id,
                    ]
                )->first();

                $pendingItems->push([
                    'document' => $representative,
                    'category' => $final ? 'unsigned' : 'unfinalized',
                    'updated_at' => optional($representative->updated_at)->timestamp ?? 0,
                ]);
            }

            return [
                'team' => $team,
                'leader' => $team->leader_name ?: '-',
                'total' => $teamFamilies->count(),
                'pending' => $pendingItems->count(),
                'done' => $done,
                'items' => $pendingItems->sortByDesc('updated_at')->values(),
            ];
        })->values();

        // Tren pembuatan SOP: total per tahun + rincian per triwulan (5 tahun terakhir).
        $currentYear = (int) now()->year;
        $trendData = collect(range($currentYear - 4, $currentYear))->map(function (int $year) use ($documents) {
            $yearDocuments = $documents->filter(
                fn (SopDocument $document) => (int) optional($document->created_at)->year === $year
            );

            $quarters = [0, 0, 0, 0];
            foreach ($yearDocuments as $document) {
                $month = max(1, (int) optional($document->created_at)->month);
                $index = intdiv($month - 1, 3);
                if ($index >= 0 && $index <= 3) {
                    $quarters[$index]++;
                }
            }

            return [
                'year' => $year,
                'total' => $yearDocuments->count(),
                'quarters' => $quarters,
            ];
        })->values();

        return view('dashboard.index', [
            'pageTitle' => 'Dashboard',
            'teamMonitoring' => $teamMonitoring,
            'trendData' => $trendData,
            'statusCounts' => [
                'draft' => SopDocument::where('status', 'draft')->count(),
                'revisi' => SopDocument::where('status', 'revisi')->count(),
                'final' => SopDocument::where('status', 'final')->count(),
            ],
        ]);
    }
}
