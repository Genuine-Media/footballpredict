@extends('admin.layout')
@section('title', 'Contact links')
@section('desc', 'The WhatsApp and Telegram buttons on the site footer. Leave a field empty to hide that button.')
@section('content')
<section class="card" style="max-width:640px">
  <div class="card-b">
    <form method="post" action="{{ route('admin.contact') }}" class="stack">
      @csrf
      <label class="field"><span>WhatsApp number</span><input class="in" name="whatsapp" value="{{ old('whatsapp', $whatsapp) }}" placeholder="2348012345678" inputmode="tel"><small>Country code first, digits only (spaces and + are removed). Leave empty to hide the WhatsApp button.</small></label>
      <label class="field"><span>Telegram link</span><input class="in" name="telegram" value="{{ old('telegram', $telegram) }}" placeholder="https://t.me/footballpredict"><small>A t.me link or @name. Leave empty to hide the Telegram button.</small></label>
      <div><button class="btn primary" type="submit">Save</button></div>
      @if ($saved)<p class="muted" style="margin:0;font-size:12px">Last saved: {{ lagos($saved, 'd/m/Y, H:i:s') }}</p>@endif
    </form>
  </div>
</section>
@endsection
