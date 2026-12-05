import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { IconExecution, IconReports } from '@/Components/Icons';
import { Button, Checkbox, cx, EmptyState, Num, PageHeader, SelectField, TextField } from '@/Components/ui';
import { countNoun, money } from '@/lib/format';
import type { Option } from '@/types';

type Row = { id: number; number: string | null; client: string; debtor: string | null; type: string; status: string; submittedOn: string | null; issuedOn: string | null; currency: string; due: string | null;
  period: Record<string, string>; cumulative: Record<string, string>; remaining: string | null };
type Total = { currency: string; period: string; due: string | null; paid: string | null; remaining: string | null };
type Report = { from: string; to: string; client: { id: number; name: string } | null; rows: Row[]; totals: Total[]; count: number; collectedCount: number };
type Filters = { from: string; to: string; client: number | null; only: boolean; sub: boolean; iss: boolean };

const cur = (c: string) => (c === 'SAR' ? 'ريال' : c);
/** مبالغ بعملاتها؛ الريال بلا رمز داخل الجدول لتخفيف القراءة */
function Amounts({ list, strong }: { list: Record<string, string>; strong?: boolean }) {
  const e = Object.entries(list);
  if (!e.length) return <span className="text-faint">—</span>;
  return <>{e.map(([c, v]) => <div key={c} className={cx('num whitespace-nowrap', strong && 'font-semibold text-positive')}><bdi dir="ltr">{money(v)}</bdi>{c !== 'SAR' && <span className="ms-1 text-[12px] text-muted">{c}</span>}</div>)}</>;
}

/** تاريخ قابل للإضافة أو التصحيح من التقرير مباشرة (يُحفظ في طلب التنفيذ نفسه) */
function DateCell({ id, field, value, label }: { id: number; field: 'submitted' | 'issued'; value: string | null; label: string }) {
  const [open, setOpen] = useState(false);
  const [v, setV] = useState(value ?? '');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const save = () => router.put(`/office/execution-collections/${id}/dates`, { field, date: v || null }, {
    preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false),
    onSuccess: () => { setOpen(false); setError(null); }, onError: (e) => setError(e.date ?? e.field ?? 'تعذّر الحفظ.'),
  });
  if (open) return (
    <div className="flex min-w-[170px] flex-col gap-1.5">
      <input type="date" aria-label={label} className="input h-9 py-1 text-[13px]" value={v} max={new Date().toISOString().slice(0, 10)} autoFocus
        onChange={(e) => setV(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); save(); } if (e.key === 'Escape') setOpen(false); }} />
      {error && <span className="text-[12px] text-negative">{error}</span>}
      <div className="flex gap-1.5">
        <button type="button" className="btn btn-primary btn-sm" disabled={busy} onClick={save}>حفظ</button>
        <button type="button" className="btn btn-ghost btn-sm" onClick={() => { setOpen(false); setV(value ?? ''); setError(null); }}>إلغاء</button>
      </div>
    </div>
  );
  return value ? (
    <button type="button" onClick={() => setOpen(true)} title={`تعديل ${label}`} className="group inline-flex items-center gap-1 whitespace-nowrap rounded-md text-start text-[13px] hover:text-ink">
      <bdi dir="ltr" className="num">{value.replaceAll('-', '/')}</bdi><span aria-hidden className="text-[11px] text-faint opacity-0 transition-opacity group-hover:opacity-100">تعديل</span>
    </button>
  ) : (
    <button type="button" onClick={() => setOpen(true)} className="whitespace-nowrap rounded-md border border-dashed border-line px-2 py-0.5 text-[12px] text-muted hover:border-ink hover:text-ink">+ أضف التاريخ</button>
  );
}

/** تقرير تحصيل طلبات التنفيذ: فترة يحددها المحامي، ولكل طلب المحصَّل خلالها والمتبقي، ثم الإجماليات */
export default function Index({ report, filters, clients }: { report: Report; filters: Filters; clients: Option[] }) {
  const [f, setF] = useState({ from: filters.from, to: filters.to, client: filters.client ? String(filters.client) : '', only: filters.only, sub: filters.sub, iss: filters.iss });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const query = (x = f) => ({ from: x.from, to: x.to, ...(x.client ? { client: x.client } : {}), ...(x.only ? { only: 1 } : {}), ...(x.sub ? { sub: 1 } : {}), ...(x.iss ? { iss: 1 } : {}) });
  const apply = (x = f) => router.get('/office/execution-collections', query(x), { preserveScroll: true, replace: true, onError: setErrors });
  // ملف PDF بالمعايير المعروضة حاليًا (المطبّقة من الخادم)
  const applied = query({ from: filters.from, to: filters.to, client: filters.client ? String(filters.client) : '', only: filters.only, sub: filters.sub, iss: filters.iss });
  const pdf = `/office/execution-collections/pdf?${new URLSearchParams(Object.entries(applied).map(([k, v]) => [k, String(v)]))}`;
  const showClient = !report.client;
  const lead = 3 + (showClient ? 1 : 0) + (filters.sub ? 1 : 0) + (filters.iss ? 1 : 0);

  return (
    <>
      <Head title="تحصيل طلبات التنفيذ" />
      <PageHeader crumbs={[{ label: 'التنفيذ', href: '/office/executions' }]} title="تقرير تحصيل طلبات التنفيذ"
        subtitle="حدّد الفترة: يظهر كل طلب تنفيذ وما حُصّل فيه خلالها، ثم إجمالي المحصَّل والمتبقي." />

      <form onSubmit={(e) => { e.preventDefault(); apply(); }} className="mist mb-5 grid gap-4 rounded-[20px] p-5 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_auto] lg:items-start">
        <TextField label="من تاريخ" type="date" required value={f.from} onChange={(e) => setF({ ...f, from: e.target.value })} error={errors.from} />
        <TextField label="إلى تاريخ" type="date" required value={f.to} onChange={(e) => setF({ ...f, to: e.target.value })} error={errors.to} />
        <SelectField label="العميل" options={clients} placeholder="كل العملاء" value={f.client} onChange={(e) => setF({ ...f, client: e.target.value })} />
        <Button variant="primary" type="submit" className="lg:mt-[26px]">عرض التقرير</Button>
        <div className="flex flex-wrap gap-x-6 gap-y-2 sm:col-span-2 lg:col-span-4">
          <Checkbox label="الطلبات التي حُصّل فيها خلال الفترة فقط" checked={f.only} onChange={(v) => { const x = { ...f, only: v }; setF(x); apply(x); }} />
          <Checkbox label="إضافة تاريخ تقديم الطلب" checked={f.sub} onChange={(v) => { const x = { ...f, sub: v }; setF(x); apply(x); }} />
          <Checkbox label="إضافة تاريخ إصدار السند" checked={f.iss} onChange={(v) => { const x = { ...f, iss: v }; setF(x); apply(x); }} />
        </div>
      </form>

      {/* الإجماليات */}
      <section className="mb-5 flex flex-wrap items-stretch gap-3" aria-label="الإجماليات">
        {report.totals.map((t) => (
          <div key={t.currency} className="contents">
            <div className="min-w-[200px] flex-1 rounded-[16px] border border-positive/25 bg-[var(--positive-soft)] px-5 py-4">
              <p className="text-[12.5px] text-muted">إجمالي المحصَّل خلال الفترة ({cur(t.currency)})</p>
              <p className="num mt-1 text-[26px] font-semibold leading-none text-positive"><bdi dir="ltr">{money(t.period)}</bdi></p>
            </div>
            <div className="min-w-[200px] flex-1 rounded-[16px] border border-line bg-surface px-5 py-4">
              <p className="text-[12.5px] text-muted">المتبقي حتى نهاية الفترة ({cur(t.currency)})</p>
              <p className="num mt-1 text-[26px] font-semibold leading-none text-ink"><bdi dir="ltr">{t.remaining !== null ? money(t.remaining) : '—'}</bdi></p>
              {t.due !== null && <p className="mt-1.5 text-[12px] text-muted">من إجمالي مطلوب <bdi dir="ltr" className="num">{money(t.due)}</bdi> · حُصّل منه <bdi dir="ltr" className="num">{money(t.paid ?? '0')}</bdi></p>}
            </div>
          </div>
        ))}
        <div className="flex min-w-[180px] flex-col justify-between gap-3 rounded-[16px] border border-line bg-surface px-5 py-4">
          <p className="text-[13px] text-muted">{countNoun(report.count, { one: 'طلب تنفيذ واحد', two: 'طلبا تنفيذ', few: 'طلبات تنفيذ', many: 'طلب تنفيذ' })}، حُصّل في <Num>{report.collectedCount}</Num> منها</p>
          <a href={pdf} className="btn btn-primary btn-sm self-start"><IconReports size={16} />تنزيل PDF</a>
        </div>
      </section>

      {report.rows.length === 0 ? <EmptyState title="لا طلبات تنفيذ ضمن هذه المعايير" icon={<IconExecution size={26} />} /> : (
        <div className="overflow-x-auto rounded-[16px] border border-line bg-surface">
          <table className="table">
            <thead><tr>
              <th>رقم الطلب</th>{showClient && <th>العميل</th>}<th>المنفذ ضده</th><th>نوع الطلب</th>
              {filters.sub && <th className="whitespace-nowrap">تاريخ تقديم الطلب</th>}{filters.iss && <th className="whitespace-nowrap">تاريخ إصدار السند</th>}
              <th className="end">المبلغ المطلوب</th><th className="end">المحصَّل خلال الفترة</th><th className="end">إجمالي المحصَّل</th><th className="end">المتبقي</th>
            </tr></thead>
            <tbody>{report.rows.map((r) => (
              <tr key={r.id}>
                <td><Link href={`/office/executions/${r.id}`} className="font-medium underline-offset-4 hover:underline">{r.number ? <Num>{r.number}</Num> : 'بلا رقم'}</Link><span className="block text-[12px] text-muted">{r.status}</span></td>
                {showClient && <td className="text-muted">{r.client}</td>}
                <td>{r.debtor ?? <span className="text-faint">—</span>}</td>
                <td className="text-[13px] text-muted">{r.type}</td>
                {filters.sub && <td><DateCell key={`s${r.id}${r.submittedOn}`} id={r.id} field="submitted" value={r.submittedOn} label="تاريخ تقديم الطلب" /></td>}
                {filters.iss && <td><DateCell key={`i${r.id}${r.issuedOn}`} id={r.id} field="issued" value={r.issuedOn} label="تاريخ إصدار السند" /></td>}
                <td className="end">{r.due !== null ? <Amounts list={{ [r.currency]: r.due }} /> : <span className="text-faint">—</span>}</td>
                <td className="end"><Amounts list={r.period} strong /></td>
                <td className="end"><Amounts list={r.cumulative} /></td>
                <td className="end font-semibold">{r.remaining !== null ? <Amounts list={{ [r.currency]: r.remaining }} /> : <span className="text-faint">—</span>}</td>
              </tr>
            ))}</tbody>
            <tfoot>{report.totals.map((t) => (
              <tr key={t.currency} className="bg-raised font-semibold text-ink">
                <td colSpan={lead} className="border-t-2 border-ink">الإجمالي ({cur(t.currency)})</td>
                <td className="end border-t-2 border-ink num"><bdi dir="ltr">{t.due !== null ? money(t.due) : '—'}</bdi></td>
                <td className="end border-t-2 border-ink num text-positive"><bdi dir="ltr">{money(t.period)}</bdi></td>
                <td className="end border-t-2 border-ink num"><bdi dir="ltr">{t.paid !== null ? money(t.paid) : '—'}</bdi></td>
                <td className="end border-t-2 border-ink num"><bdi dir="ltr">{t.remaining !== null ? money(t.remaining) : '—'}</bdi></td>
              </tr>
            ))}</tfoot>
          </table>
        </div>
      )}
    </>
  );
}
