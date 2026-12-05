@php
  $ink = '#303741'; $mist = '#e8ebec'; $line = '#dde1e3'; $muted = '#6a737d'; $text = '#262c33'; $green = '#136a43';
  $cur = fn ($c) => $c === 'SAR' ? 'ريال' : $c;
  $m = fn ($v) => $v === null ? '—' : number_format((float) $v, 2);
  $multi = fn ($list) => collect($list)->map(fn ($v, $c) => '<span class="num">'.number_format((float) $v, 2).'</span>'.($c !== 'SAR' ? ' '.e($c) : ''))->implode('<br>') ?: '<span style="color:#b3b9bf;">—</span>';
  $showClient = ! $r['client'];
  $showSubmitted ??= false; $showIssued ??= false;
  $lead = 4 + ($showClient ? 1 : 0) + ($showSubmitted ? 1 : 0) + ($showIssued ? 1 : 0);
  $d = fn ($v) => $v ? '<span class="num">'.str_replace('-', '/', $v).'</span>' : '<span style="color:#b3b9bf;">—</span>';
@endphp
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<title>تقرير تحصيل طلبات التنفيذ</title>
<style>
  body { font-family: plex, sans-serif; color: {{ $text }}; font-size: 8.8pt; line-height: 1.5; direction: rtl; }
  .num { direction: ltr; unicode-bidi: embed; }
  .muted { color: {{ $muted }}; }
  table { border-collapse: collapse; width: 100%; }
  td, th { vertical-align: middle; text-align: right; }
  .grid th { background: {{ $ink }}; color: #ffffff; font-weight: 700; font-size: 8pt; padding: 2.2mm 2mm; }
  .grid td { padding: 1.9mm 2mm; border-bottom: 0.4pt solid #e6e9ea; }
  .grid tr.alt td { background: #f8f9f9; }
  .grid .amt { text-align: left; white-space: nowrap; }
  .grid tfoot td { background: {{ $mist }}; font-weight: 700; color: {{ $ink }}; padding: 2.2mm 2mm; border-top: 0.8pt solid {{ $ink }}; }
</style>
</head>
<body>
<htmlpageheader name="hdr">
  <table><tr>
    <td style="width:10mm;"><img src="{{ $logo }}" style="height:8.5mm;"></td>
    <td style="padding:0 2.5mm;">
      <div style="font-weight:700; font-size:8.8pt; color:{{ $ink }};">{{ config('office.name') }}</div>
      <div style="font-size:7pt;" class="muted">ترخيص رقم <span class="num">{{ config('office.license_number') }}</span></div>
    </td>
    <td style="text-align:left; font-size:7.6pt;" class="muted">تقرير تحصيل طلبات التنفيذ · <span class="num">{{ $r['from'] }}</span> — <span class="num">{{ $r['to'] }}</span></td>
  </tr></table>
  <div style="border-bottom:0.6pt solid {{ $ink }}; margin-top:1.2mm;"></div>
</htmlpageheader>
<htmlpagefooter name="ftr">
  <table style="font-size:7.2pt;" class="muted"><tr>
    <td>صدر في <span class="num">{{ $issuedAt }}</span> · سري</td>
    <td style="text-align:left;"><span class="num">{PAGENO}</span> / <span class="num">{nbpg}</span></td>
  </tr></table>
</htmlpagefooter>
<sethtmlpageheader name="hdr" value="on" show-this-page="1" />
<sethtmlpagefooter name="ftr" value="on" />

{{-- العنوان والملخص --}}
<table style="background:{{ $mist }};"><tr>
  <td style="padding:4.5mm 6mm;">
    <div style="font-size:8pt;" class="muted">تقرير التحصيل</div>
    <div style="font-size:15pt; font-weight:700; color:{{ $ink }}; line-height:1.35;">تحصيل طلبات التنفيذ{{ $r['client'] ? ' — '.$r['client']['name'] : '' }}</div>
    <div style="font-size:8.8pt; color:#3d4650;">الفترة من <span class="num">{{ $r['from'] }}</span> إلى <span class="num">{{ $r['to'] }}</span> · <span class="num">{{ $r['count'] }}</span> طلب تنفيذ، حُصّل في <span class="num">{{ $r['collectedCount'] }}</span> منها</div>
  </td>
  @foreach($r['totals'] as $t)
  <td style="width:44mm; padding:3mm 3mm 3mm 0;">
    <table><tr><td style="background:#ffffff; border:0.5pt solid #b9dccb; padding:2.4mm 3mm;">
      <div style="font-size:7.4pt;" class="muted">المحصَّل خلال الفترة ({{ $cur($t['currency']) }})</div>
      <div style="font-size:13pt; font-weight:700; color:{{ $green }};" class="num">{{ $m($t['period']) }}</div>
    </td></tr></table>
  </td>
  <td style="width:44mm; padding:3mm 3mm 3mm 0;">
    <table><tr><td style="background:#ffffff; border:0.5pt solid {{ $line }}; padding:2.4mm 3mm;">
      <div style="font-size:7.4pt;" class="muted">المتبقي حتى نهاية الفترة ({{ $cur($t['currency']) }})</div>
      <div style="font-size:13pt; font-weight:700; color:{{ $ink }};" class="num">{{ $m($t['remaining']) }}</div>
    </td></tr></table>
  </td>
  @endforeach
</tr></table>

<table class="grid" style="margin-top:4mm;">
  <thead><tr>
    <th style="width:7mm;">#</th>
    <th>رقم الطلب</th>
    @if($showClient)<th>العميل</th>@endif
    <th>المنفذ ضده</th>
    <th>نوع الطلب</th>
    @if($showSubmitted)<th style="white-space:nowrap;">تاريخ تقديم الطلب</th>@endif
    @if($showIssued)<th style="white-space:nowrap;">تاريخ إصدار السند</th>@endif
    <th class="amt">المبلغ المطلوب</th>
    <th class="amt">المحصَّل خلال الفترة</th>
    <th class="amt">إجمالي المحصَّل</th>
    <th class="amt">المتبقي</th>
  </tr></thead>
  <tbody>
  @forelse($r['rows'] as $i => $row)
    <tr class="{{ $i % 2 ? 'alt' : '' }}">
      <td class="muted num">{{ $i + 1 }}</td>
      <td class="num" style="font-weight:700;">{{ $row['number'] ?: '—' }}</td>
      @if($showClient)<td>{{ $row['client'] }}</td>@endif
      <td>{{ $row['debtor'] ?: '—' }}</td>
      <td style="font-size:7.8pt;" class="muted">{{ $row['type'] }}</td>
      @if($showSubmitted)<td style="white-space:nowrap;">{!! $d($row['submittedOn']) !!}</td>@endif
      @if($showIssued)<td style="white-space:nowrap;">{!! $d($row['issuedOn']) !!}</td>@endif
      <td class="amt"><span class="num">{{ $m($row['due']) }}</span>@if($row['due'] !== null && $row['currency'] !== 'SAR') {{ $row['currency'] }}@endif</td>
      <td class="amt" style="{{ $row['period'] ? 'color:'.$green.'; font-weight:700;' : '' }}">{!! $multi($row['period']) !!}</td>
      <td class="amt">{!! $multi($row['cumulative']) !!}</td>
      <td class="amt" style="font-weight:700;"><span class="num">{{ $m($row['remaining']) }}</span>@if($row['remaining'] !== null && $row['currency'] !== 'SAR') {{ $row['currency'] }}@endif</td>
    </tr>
  @empty
    <tr><td colspan="{{ $lead + 4 }}" class="muted" style="text-align:center; padding:6mm;">لا توجد طلبات تنفيذ ضمن هذه المعايير.</td></tr>
  @endforelse
  </tbody>
  @if(count($r['rows']))
  <tfoot>
  @foreach($r['totals'] as $t)
    <tr>
      <td colspan="{{ $lead }}">الإجمالي ({{ $cur($t['currency']) }})</td>
      <td class="amt num">{{ $m($t['due']) }}</td>
      <td class="amt num" style="color:{{ $green }};">{{ $m($t['period']) }}</td>
      <td class="amt num">{{ $m($t['paid']) }}</td>
      <td class="amt num">{{ $m($t['remaining']) }}</td>
    </tr>
  @endforeach
  </tfoot>
  @endif
</table>

<div style="margin-top:3mm; font-size:7.4pt;" class="muted">«إجمالي المحصَّل» هو كل ما قُبض حتى نهاية الفترة، و«المتبقي» هو المبلغ المطلوب ناقصًا إجمالي المحصَّل. المبالغ بالريال ما لم تُذكر عملة أخرى.</div>
</body>
</html>
