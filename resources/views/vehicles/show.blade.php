@extends('layouts.dashboard')

@section('title', $vehicle->plate_number)
@section('breadcrumb', 'Vehicle Details')

@section('content')
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <a href="{{ route('vehicles.index') }}" class="text-sm font-semibold text-slate-500 hover:text-slate-900">← Vehicle Registry</a>
            <h1 class="mt-3 text-3xl font-bold text-slate-900">{{ $vehicle->plate_number }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ $vehicle->make }} {{ $vehicle->model }} · {{ $vehicle->status }}</p>
        </div>
        <div class="flex gap-3">
            <a href="{{ route('vehicles.edit', $vehicle) }}" class="inline-flex h-10 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700">Edit Vehicle</a>
            <a href="{{ route('employees.show', $vehicle->employee) }}" class="inline-flex h-10 items-center rounded-lg bg-blue-700 px-4 text-sm font-semibold text-white">View Owner</a>
        </div>
    </div>
    <section class="grid gap-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:grid-cols-2 lg:grid-cols-3">
        @foreach ([
            'Employee Owner' => $vehicle->employee?->name ?? 'Unknown',
            'Employee ID' => $vehicle->employee?->employee_id ?? '—',
            'Make / Model' => $vehicle->make.' '.$vehicle->model,
            'Color' => $vehicle->color,
            'Vehicle Type' => $vehicle->vehicle_type,
            'Chassis / VIN' => $vehicle->vin ?: 'Not provided',
            'Registration Date' => $vehicle->registration_date->format('M j, Y'),
            'Expiration Date' => $vehicle->expiration_date->format('M j, Y'),
            'Pass Status' => $vehicle->status,
        ] as $label => $value)
            <div><p class="text-xs font-bold uppercase tracking-wide text-slate-400">{{ $label }}</p><p class="mt-1 font-semibold text-slate-800">{{ $value }}</p></div>
        @endforeach
    </section>
    <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="font-bold text-slate-900">QR Vehicle Pass</h2>
        @if ($qrCode)
            <div class="mt-4 flex flex-col items-start gap-4 sm:flex-row sm:items-center">
                <img src="data:image/svg+xml;base64,{{ $qrCode }}" alt="Signed QR pass for {{ $vehicle->plate_number }}" class="h-56 w-56 rounded-lg border border-slate-200 bg-white p-2">
                <div>
                    <p class="max-w-md text-sm leading-6 text-slate-600">This unique QR pass is signed by the application and checked against the current vehicle status and expiration date at the selected gate.</p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <a href="{{ route('vehicles.pass.download', $vehicle) }}" class="inline-flex h-10 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">Download QR</a>
                        <a href="{{ route('vehicles.pass.print', $vehicle) }}" class="inline-flex h-10 items-center rounded-lg bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800">Print QR</a>
                    </div>
                </div>
            </div>
        @else
            <p class="mt-2 text-sm text-slate-600">Issue a signed QR pass for this active vehicle. Issuing another pass invalidates the previous one.</p>
        @endif
        <form method="POST" action="{{ route('vehicles.pass.issue', $vehicle) }}" data-alert-action="create" class="mt-4">
            @csrf
            <button class="h-10 rounded-lg bg-[#172b3a] px-4 text-sm font-semibold text-white hover:bg-[#10212d]">{{ $qrCode ? 'Renew QR Pass' : 'Issue QR Pass' }}</button>
        </form>
    </section>
    <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 class="font-bold text-slate-900">Pass Status</h2>
        <form method="POST" action="{{ route('vehicles.status', $vehicle) }}" data-alert-action="update" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            <label class="text-sm font-medium text-slate-700">Change status
                <select name="status" class="mt-1 block h-10 rounded-lg border border-slate-300 bg-white px-3">
                    @foreach (['Active', 'Suspended', 'Revoked'] as $option)
                        <option value="{{ $option }}" @selected($vehicle->status === $option)>{{ $option }}</option>
                    @endforeach
                </select>
            </label>
            <button class="h-10 rounded-lg border border-slate-300 px-4 text-sm font-semibold hover:bg-slate-50">Update Status</button>
        </form>
    </section>
@endsection
