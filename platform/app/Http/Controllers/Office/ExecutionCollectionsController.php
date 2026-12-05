<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ExecutionRequest;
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
            'sub' => 'nullable|boolean', 'iss' => 'nullable|boolean',
        ], ['to.after_or_equal' => 'تاريخ النهاية يجب أن يكون في يوم البداية أو بعده.']);

        return [
            'from' => $f['from'] ?? today_local()->startOfMonth()->toDateString(),
            'to' => $f['to'] ?? today_local()->toDateString(),
            'client' => isset($f['client']) ? (int) $f['client'] : null,
            'only' => (bool) ($f['only'] ?? false),
            // أعمدة اختيارية: تاريخ تقديم الطلب، وتاريخ إصدار السند
            'sub' => (bool) ($f['sub'] ?? false),
            'iss' => (bool) ($f['iss'] ?? false),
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

    /** إضافة أو تصحيح تاريخ تقديم الطلب وتاريخ إصدار السند من التقرير مباشرة */
    public function dates(Request $request, ExecutionRequest $execution)
    {
        $data = $request->validate(['field' => 'required|in:submitted,issued', 'date' => 'nullable|date|before_or_equal:'.today_local()->toDateString()],
            ['date.before_or_equal' => 'التاريخ لا يكون في المستقبل.', 'date.date' => 'تاريخ غير صحيح.']);
        $column = $data['field'] === 'submitted' ? 'submitted_on' : ExecutionCollectionsReport::issuedField($execution);
        $old = $execution->{$column}?->toDateString();
        $execution->forceFill([$column => $data['date'] ?? null])->save();
        Audit::log('execution.date_updated', $execution, ['field' => $column, 'from' => $old, 'to' => $data['date'] ?? null]);

        return back()->with('success', $data['field'] === 'submitted' ? 'حُفظ تاريخ تقديم الطلب.' : 'حُفظ تاريخ إصدار السند.');
    }

    public function pdf(Request $request, PdfRenderer $pdf)
    {
        $f = $this->filters($request);
        $r = $this->report->build($f['from'], $f['to'], $f['client'], $f['only']);
        Audit::log('report.execution_collections', null, ['from' => $f['from'], 'to' => $f['to'], 'client' => $f['client']]);
        $html = view('reports.execution-collections', [
            'r' => $r, 'showSubmitted' => $f['sub'], 'showIssued' => $f['iss'], 'logo' => 'data:image/png;base64,'.base64_encode(file_get_contents(resource_path('brand/logo-mark.png'))),
            'issuedAt' => now(config('office.display_timezone'))->format('Y-m-d'),
        ])->render();
        $bytes = $pdf->render($html, 'تقرير تحصيل طلبات التنفيذ', 'A4-L');

        return response($bytes, 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="execution-collections-'.$f['from'].'-'.$f['to'].'.pdf"', 'Cache-Control' => 'no-store, private']);
    }
}
