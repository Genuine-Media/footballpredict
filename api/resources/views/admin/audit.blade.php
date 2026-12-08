@extends('admin.layout')
@section('eyebrow', 'Administration')
@section('eyebrow-class', 'blue')
@section('title', 'Audit Logs')
@section('desc', 'Every administrative action, sign-in and change, with who made it and when.')
@section('aside')<div class="who-card"><span>Total records</span><b style="font-size:26px">{{ number_format($total) }}</b><span>Super Admin only</span></div>@endsection
@section('content')
<section class="card pad">
  <form method="get" action="{{ route('admin.audit') }}" class="filters">
    <label class="field grow"><span>Search</span><input class="in" type="search" name="q" value="{{ $f['q'] }}" placeholder="Admin, action, description…"></label>
    <label class="field"><span>Action</span><select class="sel" name="action"><option value="">All actions</option>@foreach ($actions as $a)<option @selected($f['action'] === $a)>{{ $a }}</option>@endforeach</select></label>
    <label class="field"><span>From</span><input class="in" type="date" name="from" value="{{ $f['from'] }}"></label>
    <label class="field"><span>To</span><input class="in" type="date" name="to" value="{{ $f['to'] }}"></label>
    <button class="btn primary" type="submit">Apply</button>
    <a class="btn ghost" href="{{ route('admin.audit') }}">Clear</a>
  </form>
</section>
<section class="card">
  <div class="card-h"><div><p class="eyebrow">Security &amp; operations</p><h2>Administrative activity</h2></div><a class="btn ghost sm" href="{{ request()->fullUrl() }}">Refresh</a></div>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>Time</th><th>Administrator</th><th>Action</th><th>Target</th><th>Description</th></tr></thead>
    <tbody>
      @forelse ($rows as $a)
        <tr>
          <td style="white-space:nowrap">{{ lagos($a->created_at, 'd/m/Y, H:i:s') }}</td>
          <td><b>{{ $a->user_name }}</b>@if ($a->user)<span class="sub">{{ $a->user->email }}</span>@endif</td>
          <td><span class="code">{{ $a->action }}</span></td>
          <td style="white-space:nowrap">{{ $a->details['target'] ?? '–' }}</td>
          <td>{{ $a->summary }}</td>
        </tr>
      @empty
        <tr><td colspan="5"><div class="empty"><b>No records</b>Nothing matches these filters.</div></td></tr>
      @endforelse
    </tbody>
  </table></div>
  @if ($rows->hasPages())<div class="card-b" style="display:flex;justify-content:space-between;align-items:center"><span class="muted">Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span><span style="display:flex;gap:8px">@if ($rows->previousPageUrl())<a class="btn ghost sm" href="{{ $rows->previousPageUrl() }}">← Newer</a>@endif @if ($rows->nextPageUrl())<a class="btn ghost sm" href="{{ $rows->nextPageUrl() }}">Older →</a>@endif</span></div>@endif
</section>
@endsection
