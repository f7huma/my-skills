<?php

namespace App\Services\Reports;

use App\Models\Client;
use App\Models\Collection;
use App\Models\ExecutionRequest;
use App\Models\Money;
use Carbon\CarbonInterface;

/**
 * تقرير تحصيل طلبات التنفيذ لفترة محددة:
 * لكل طلب: المبلغ المطلوب، المحصَّل خلال الفترة، إجمالي المحصَّل حتى نهاية الفترة، والمتبقي.
 * المجاميع لكل عملة على حدة، وكل الحساب العشري في PostgreSQL (numeric) دون أعداد عشرية تقريبية.
 */
class ExecutionCollectionsReport
{
    public function build(string $from, string $to, ?int $clientId = null, bool $onlyCollected = false): array
    {
        $requests = ExecutionRequest::with(['client:id,name', 'parties'])
            ->where('status', '!=', 'draft')
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            // الطلبات المقدَّمة قبل نهاية الفترة (أو بلا تاريخ تقديم مسجّل)
            ->where(fn ($q) => $q->whereNull('submitted_on')->orWhereDate('submitted_on', '<=', $to))
            ->get();
        $ids = $requests->pluck('id');

        $sum = fn ($q) => $q->selectRaw('execution_request_id, currency, sum(amount)::text as total')
            ->groupBy('execution_request_id', 'currency')->get()->groupBy('execution_request_id');
        $base = fn () => Collection::whereIn('execution_request_id', $ids)->where('kind', 'received');
        $inPeriod = $sum($base()->whereBetween('occurred_on', [$from, $to]));
        $toDate = $sum($base()->where('occurred_on', '<=', $to));

        $rows = [];
        foreach ($requests as $e) {
            $due = $e->amount_claimed ?? $e->note_amount;
            $cur = $e->amount_claimed !== null ? $e->currency : ($e->note_currency ?: $e->currency);
            $period = ($inPeriod[$e->id] ?? collect())->mapWithKeys(fn ($r) => [$r->currency => Money::normalize($r->total)])->all();
            $cumulative = ($toDate[$e->id] ?? collect())->mapWithKeys(fn ($r) => [$r->currency => Money::normalize($r->total)])->all();
            if ($onlyCollected && ! $period) {
                continue;
            }
            $paid = $cumulative[$cur] ?? '0.00';
            $remaining = $due !== null ? self::sub((string) $due, $paid) : null;
            $rows[] = [
                'id' => $e->id, 'number' => $e->request_number, 'client' => $e->client->name,
                'debtor' => $e->parties->where('role', 'respondent')->pluck('name')->implode('، ') ?: null,
                'type' => ExecutionRequest::EXECUTION_TYPES[$e->execution_type].' — '.($e->instrument_type === 'other' ? ($e->instrument_label ?: 'أخرى') : ExecutionRequest::INSTRUMENT_TYPES[$e->instrument_type]),
                'status' => ExecutionRequest::STATUSES[$e->status] ?? $e->status,
                'submittedOn' => $e->submitted_on?->toDateString(), 'issuedOn' => self::issuedOn($e)?->toDateString(),
                'currency' => $cur, 'due' => $due !== null ? Money::normalize((string) $due) : null,
                'period' => $period, 'cumulative' => $cumulative,
                'remaining' => $remaining !== null && self::cmp($remaining, '0') < 0 ? '0.00' : $remaining,
            ];
        }
        // ترتيب: الأعلى تحصيلًا في الفترة أولًا، ثم حسب العميل
        usort($rows, fn ($a, $b) => [(bool) $b['period'], $a['client'], (string) $a['number']] <=> [(bool) $a['period'], $b['client'], (string) $b['number']]);

        // الإجماليات لكل عملة
        $totals = [];
        foreach ($rows as $r) {
            foreach ($r['period'] as $c => $v) {
                $totals[$c]['period'] = self::add($totals[$c]['period'] ?? '0', $v);
            }
            if ($r['due'] !== null) {
                $c = $r['currency'];
                $totals[$c]['due'] = self::add($totals[$c]['due'] ?? '0', $r['due']);
                $totals[$c]['paid'] = self::add($totals[$c]['paid'] ?? '0', $r['cumulative'][$c] ?? '0');
                $totals[$c]['remaining'] = self::add($totals[$c]['remaining'] ?? '0', $r['remaining']);
            }
        }
        $totals = collect($totals)->map(fn ($t, $c) => ['currency' => $c, 'period' => $t['period'] ?? '0.00', 'due' => $t['due'] ?? null,
            'paid' => $t['paid'] ?? null, 'remaining' => $t['remaining'] ?? null])->sortBy(fn ($t) => $t['currency'] === 'SAR' ? 0 : 1)->values()->all();

        return [
            'from' => $from, 'to' => $to, 'client' => $clientId ? Client::find($clientId)?->only(['id', 'name']) : null,
            'rows' => $rows, 'totals' => $totals,
            'count' => count($rows), 'collectedCount' => count(array_filter($rows, fn ($r) => (bool) $r['period'])),
        ];
    }

    /** تاريخ إصدار السند: تاريخ الصك لصك الحكم وللأنواع الأخرى، وتاريخ الإصدار للسند لأمر */
    public static function issuedOn(ExecutionRequest $e): ?CarbonInterface
    {
        return $e->instrument_type === 'electronic_promissory_note' ? $e->note_issued_on : $e->deed_date;
    }

    public static function issuedField(ExecutionRequest $e): string
    {
        return $e->instrument_type === 'electronic_promissory_note' ? 'note_issued_on' : 'deed_date';
    }

    // حساب دقيق بالهللات (أعداد صحيحة) — لا أعداد عشرية تقريبية في المبالغ
    private static function cents(string $v): int
    {
        $v = Money::normalize($v);
        $neg = str_starts_with($v, '-');
        [$i, $d] = explode('.', ltrim($v, '-'));
        $c = (int) $i * 100 + (int) str_pad(substr($d, 0, 2), 2, '0');

        return $neg ? -$c : $c;
    }

    private static function money(int $c): string
    {
        return ($c < 0 ? '-' : '').intdiv(abs($c), 100).'.'.str_pad((string) (abs($c) % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function add(string $a, string $b): string
    {
        return self::money(self::cents($a) + self::cents($b));
    }

    private static function sub(string $a, string $b): string
    {
        return self::money(self::cents($a) - self::cents($b));
    }

    private static function cmp(string $a, string $b): int
    {
        return self::cents($a) <=> self::cents($b);
    }
}
