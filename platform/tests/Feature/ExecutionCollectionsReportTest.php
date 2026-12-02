<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Collection;
use App\Models\ExecutionRequest;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\TestCase;

/** تقرير تحصيل طلبات التنفيذ: المحصَّل خلال الفترة لكل طلب، والإجماليات، والمتبقي */
class ExecutionCollectionsReportTest extends TestCase
{
    private function exec(Client $c, string $number, ?string $amount, string $status = 'submitted'): ExecutionRequest
    {
        return ExecutionRequest::forceCreate(['reference' => 'EX-T-'.$number, 'client_id' => $c->id, 'execution_type' => 'financial',
            'instrument_type' => 'judgment_deed', 'request_number' => $number, 'status' => $status, 'amount_claimed' => $amount, 'currency' => 'SAR']);
    }

    private function pay(ExecutionRequest $e, string $amount, string $on, string $kind = 'received'): void
    {
        Collection::forceCreate(['client_id' => $e->client_id, 'execution_request_id' => $e->id, 'kind' => $kind, 'source' => 'execution',
            'amount' => $amount, 'currency' => 'SAR', 'occurred_on' => $on, 'entry_key' => (string) Str::uuid()]);
    }

    public function test_collected_in_period_totals_and_remaining_are_exact(): void
    {
        $this->demo();
        Collection::query()->delete();
        ExecutionRequest::query()->update(['status' => 'draft']); // نعزل بيانات العرض التجريبي
        $a = Client::forceCreate(['name' => 'عميل أ', 'type' => 'company']);
        $b = Client::forceCreate(['name' => 'عميل ب', 'type' => 'company']);
        $e1 = $this->exec($a, '1001', '10000.00');
        $e2 = $this->exec($a, '1002', '5000.10');
        $e3 = $this->exec($b, '2001', '800.00');
        $this->exec($a, '1003', null, 'draft'); // المسودة لا تدخل

        $this->pay($e1, '1500.25', '2026-11-03');
        $this->pay($e1, '0.10', '2026-11-30');
        $this->pay($e1, '2000.00', '2026-10-15'); // قبل الفترة: يدخل الإجمالي والمتبقي لا المحصَّل خلال الفترة
        $this->pay($e1, '999.00', '2026-12-05'); // بعد الفترة: لا يدخل شيئًا
        $this->pay($e2, '5000.10', '2026-11-10');
        $this->pay($e3, '300.00', '2026-11-11', 'seized'); // محجوز لا مقبوض

        $lawyer = $this->lawyer();
        $r = $this->actingAs($lawyer)->get('/office/execution-collections?from=2026-11-01&to=2026-11-30')->assertOk()->viewData('page')['props']['report'];
        $rows = collect($r['rows'])->keyBy('number');
        $this->assertSame(['1001', '1002', '2001'], $rows->keys()->map(fn ($k) => (string) $k)->sort()->values()->all());
        $this->assertSame(['SAR' => '1500.35'], $rows['1001']['period']);
        $this->assertSame(['SAR' => '3500.35'], $rows['1001']['cumulative']);
        $this->assertSame('6499.65', $rows['1001']['remaining']);
        $this->assertSame('0.00', $rows['1002']['remaining']);
        $this->assertSame([], $rows['2001']['period']);
        $this->assertSame('800.00', $rows['2001']['remaining']);
        $t = $r['totals'][0];
        $this->assertSame(['SAR', '6500.45', '15800.10', '8500.45', '7299.65'], [$t['currency'], $t['period'], $t['due'], $t['paid'], $t['remaining']]);
        $this->assertSame(2, $r['collectedCount']);

        // تصفية بعميل، وبالطلبات المحصَّل فيها فقط
        $one = $this->get("/office/execution-collections?from=2026-11-01&to=2026-11-30&client={$b->id}")->viewData('page')['props']['report'];
        $this->assertSame(['2001'], array_column($one['rows'], 'number'));
        $only = $this->get('/office/execution-collections?from=2026-11-01&to=2026-11-30&only=1')->viewData('page')['props']['report'];
        $this->assertEqualsCanonicalizing(['1001', '1002'], array_column($only['rows'], 'number'));
        $this->get('/office/execution-collections?from=2026-11-30&to=2026-11-01')->assertSessionHasErrors('to');

        $pdf = $this->get('/office/execution-collections/pdf?from=2026-11-01&to=2026-11-30')->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $cfo = User::where('email', 'cfo@example.test')->first();
        $this->actingAs($cfo)->get('/office/execution-collections')->assertForbidden();
        $this->actingAs($cfo)->get('/office/execution-collections/pdf')->assertForbidden();
    }
}
