<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vehicle QR Pass — {{ $vehicle->plate_number }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 32px;
            background: #f1f5f9;
            color: #0f172a;
            font-family: Arial, sans-serif;
        }
        .pass {
            width: min(100%, 520px);
            margin: 0 auto;
            padding: 32px;
            border: 1px solid #cbd5e1;
            border-radius: 16px;
            background: #fff;
            text-align: center;
        }
        .pass img {
            display: block;
            width: min(100%, 320px);
            height: auto;
            margin: 24px auto;
        }
        h1 { margin: 0; font-size: 24px; }
        p { margin: 8px 0; color: #475569; }
        .plate { color: #0f172a; font-size: 20px; font-weight: 700; }
        .print-actions { display: flex; justify-content: center; gap: 12px; margin-top: 24px; }
        .print-actions a, .print-actions button {
            padding: 10px 16px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #fff;
            color: #0f172a;
            font: inherit;
            text-decoration: none;
            cursor: pointer;
        }
        @page { margin: 12mm; }
        @media print {
            body { padding: 0; background: #fff; }
            .pass { width: 100%; border: 0; border-radius: 0; }
            .print-actions { display: none; }
        }
    </style>
</head>
<body>
    <main class="pass">
        <h1>Vehicle QR Pass</h1>
        <p class="plate">{{ $vehicle->plate_number }}</p>
        <p>{{ $vehicle->make }} {{ $vehicle->model }} · {{ $vehicle->vehicle_type }}</p>
        <img src="data:image/svg+xml;base64,{{ $qrCode }}" alt="Unique QR pass for vehicle {{ $vehicle->plate_number }}">
        <p>Registered to {{ $vehicle->employee?->name ?? 'Unknown' }}</p>
        <p>Valid through {{ $vehicle->expiration_date->format('M j, Y') }} while the vehicle and owner remain active.</p>
        <div class="print-actions">
            <button type="button" onclick="window.print()">Print QR Pass</button>
            <a href="{{ route('vehicles.show', $vehicle) }}">Back to Vehicle</a>
        </div>
    </main>
</body>
</html>
