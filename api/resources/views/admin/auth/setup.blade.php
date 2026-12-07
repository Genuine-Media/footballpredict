@extends('admin.auth.layout')
@section('title', 'Set up two-step sign-in')
@section('content')
<h1>Set up two-step sign-in</h1>
<p class="lead">Every admin needs it. Open an authenticator app (Google Authenticator, Microsoft Authenticator or Authy) and scan this code.</p>
<div id="qr" aria-label="QR code for your authenticator app"></div>
<p class="lead" style="text-align:center">Can't scan? Enter this key by hand:<br><b class="mono" style="font-size:15px;color:#111;word-break:break-all">{{ trim(chunk_split($secret, 4, ' ')) }}</b></p>
<form method="post" action="{{ route('admin.setup') }}" novalidate>
  @csrf
  <label class="f"><span>Then type the 6-digit code it shows</span>
    <input class="i mono" name="code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" placeholder="••••••" required aria-invalid="{{ $errors->has('code') ? 'true' : 'false' }}">
  </label>
  @error('code')<p class="err" role="alert">{{ $message }}</p>@enderror
  <button class="btn" type="submit">Turn on two-step sign-in</button>
</form>
@endsection
@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>try { new QRCode(document.getElementById('qr'), { text: @json($uri), width: 180, height: 180 }) } catch (e) {}</script>
@endpush
