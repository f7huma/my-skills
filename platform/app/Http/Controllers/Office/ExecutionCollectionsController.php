<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Services\Audit;
use App\Services\Reports\ExecutionCollectionsReport;
use App\Services\Reports\PdfRenderer;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** تقرير تحصيل طلبات التنفيذ لفترة يحددها المحامي — شاشة وPDF */
class ExecutionCollectionsController extends Controller
{
    public function __construct(private ExecutionCollectionsReport $report) {}

    private function filters(Request $request): array
    {
        $f = $request->validate([
            'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'client' => 'nullable|integer|exists:clients,id', 'only' => 'nullable|boolean',
        ], ['to.after_or_equal' => 'تاريخ النهاية يجب أن يكون في يوم البداية أو بعده.']);

        return [
            'from' => $f['from'] ?? today_local()->startOfMonth()->toDateString(),
            'to' => $f['to'] ?? today_local()->toDateString(),
            'client' => isset($f['client']) ? (int) $f['client'] : null,
            'only' => (bool) ($f['only'] ?? false),
        ];
    }

    public function index(Request $request)
    {
        $f = $this->filters($request);

        return Inertia::render('Office/ExecutionCollections/Index', [
            'report' => $this->report->build($f['from'], $f['to'], $f['client'], $f['only']),
            'filters' => $f,
            'clients' => Client::whereNull('archived_at')->orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['value' => $c->id, 'label' => $c->name]),
        ]);
    }

    public function pdf(Request $request, PdfRenderer $pdf)
    {
        $f = $this->filters($request);
        $r = $this->report->build($f['from'], $f['to'], $f['client'], $f['only']);
        Audit::log('report.execution_collections', null, ['from' => $f['from'], 'to' => $f['to'], 'client' => $f['client']]);
        $html = view('reports.execution-collections', [
            'r' => $r, 'logo' => 'data:image/png;base64,'.base64_encode(file_get_contents(resource_path('brand/logo-mark.png'))),
            'issuedAt' => now(config('office.display_timezone'))->format('Y-m-d'),
        ])->render();
        $bytes = $pdf->render($html, 'تقرير تحصيل طلبات التنفيذ', 'A4-L');

        return response($bytes, 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="execution-collections-'.$f['from'].'-'.$f['to'].'.pdf"', 'Cache-Control' => 'no-store, private']);
    }
}
