@extends('layouts.dashboard')

@section('title', 'Gate Scanner')
@section('breadcrumb', 'Gate Scanner')

@section('content')
    <div class="mx-auto mb-6 w-full max-w-3xl">
        <p class="text-xs font-bold uppercase tracking-[0.18em] text-blue-700">Guard access</p>
        <h1 class="mt-2 text-3xl font-bold tracking-tight text-slate-900">Gate QR Scanner</h1>
        <p class="mt-2 text-sm leading-6 text-slate-500">Camera access is requested automatically. Point your phone’s rear camera at a registered vehicle QR pass.</p>
    </div>
    <section class="mx-auto w-full max-w-3xl rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
        @if (! $scannerReady)
            <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900" role="alert">
                Scanning requires exactly one active gate so each scan is logged at the right location. Ask an administrator to configure a single active gate in Settings.
            </div>
        @endif
        <form method="POST" action="{{ route('gate-scanner.scan') }}" data-qr-scanner-form data-scanner-ready="{{ $scannerReady ? 'true' : 'false' }}">
            @csrf
            <input type="hidden" name="code" data-qr-code>
            <div class="mx-auto w-64 max-w-full">
                <div class="relative aspect-square overflow-hidden rounded-xl bg-slate-950">
                    <video data-camera-preview playsinline muted autoplay class="size-full object-cover"></video>
                    <div class="pointer-events-none absolute inset-[12%] rounded-lg border-2 border-white/80 shadow-[0_0_0_999px_rgb(2_6_23_/_35%)]" aria-hidden="true"></div>
                </div>
            </div>
            <p data-camera-message class="mt-3 min-h-6 text-center text-sm leading-6 text-slate-600" aria-live="polite">
                @if ($scannerReady)
                    Requesting camera permission… Keep the QR code inside the frame.
                @else
                    Camera access will start after an administrator configures exactly one active gate.
                @endif
            </p>
        </form>
        <div data-scan-result role="status" aria-live="assertive" class="mt-5 min-h-16 rounded-xl border border-slate-200 bg-slate-50 p-4 text-center text-base font-semibold text-slate-700">
            @if (session('scan_result'))
                <span class="font-bold">{{ session('scan_result')['scan_result'] }}:</span>
                {{ session('scan_result')['message'] }}
            @else
                Scan result will appear here.
            @endif
        </div>
    </section>
@endsection
