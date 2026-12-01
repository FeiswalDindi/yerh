<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Print &amp; Dispatch Pack — {{ $record->recipient_name }}</title>
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 24px;
      background: #f1f4f9;
      color: #192c57;
      font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    }
    .toolbar {
      max-width: 980px;
      margin: 0 auto 20px;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      background: #ffffff;
      border: 1px solid #d5deeb;
      padding: 12px 16px;
    }
    .toolbar button {
      background: #192c57;
      color: #ffffff;
      border: 0;
      padding: 10px 18px;
      font-weight: 700;
      cursor: pointer;
    }
    .sheet {
      max-width: 980px;
      margin: 0 auto 28px;
      background: #ffffff;
      box-shadow: 0 8px 30px rgba(25, 44, 87, 0.1);
    }
    .certificate {
      padding: 48px 56px;
      border: 10px solid #192c57;
      outline: 3px solid #cbae2d;
      outline-offset: -18px;
      text-align: center;
      min-height: 620px;
      display: flex;
      flex-direction: column;
      justify-content: center;
      gap: 14px;
    }
    .eyebrow {
      margin: 0;
      font-size: 13px;
      font-weight: 800;
      letter-spacing: 0.16em;
      text-transform: uppercase;
      color: #9e8114;
    }
    .cert-title {
      margin: 0;
      font-size: 38px;
      letter-spacing: 0.02em;
      color: #192c57;
    }
    .cert-recipient {
      margin: 8px 0;
      font-size: 32px;
      color: #11203e;
      border-bottom: 2px solid #cbae2d;
      display: inline-block;
      padding: 0 28px 8px;
      align-self: center;
    }
    .cert-course {
      margin: 4px 0 0;
      font-size: 20px;
      font-weight: 700;
      color: #192c57;
    }
    .cert-meta {
      margin-top: 28px;
      padding-top: 16px;
      border-top: 1px solid #d5deeb;
      display: flex;
      justify-content: space-between;
      font-size: 12px;
      color: #475569;
    }
    .packing-slip {
      padding: 32px 40px;
      border: 1px solid #cbd5e1;
      page-break-before: always;
    }
    .packing-slip h2 {
      margin: 0 0 16px;
      font-size: 20px;
      border-bottom: 2px solid #192c57;
      padding-bottom: 8px;
    }
    .slip-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 16px 24px;
      margin-bottom: 20px;
    }
    .slip-grid dt {
      font-size: 11px;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: #64748b;
      margin-bottom: 4px;
    }
    .slip-grid dd {
      margin: 0;
      font-size: 15px;
      font-weight: 600;
      color: #0f172a;
    }
    .checklist {
      margin-top: 18px;
      padding: 14px 18px;
      background: #f8fafc;
      border: 1px dashed #94a3b8;
      font-size: 13px;
      line-height: 1.8;
    }
    @media print {
      body { padding: 0; background: #ffffff; }
      .toolbar { display: none; }
      .sheet { box-shadow: none; margin: 0; max-width: none; }
    }
  </style>
</head>
<body>
  <div class="toolbar">
    <div>
      <strong>YERH Print &amp; Dispatch Pack</strong> · Request #{{ $record->id }} · Status: {{ strtoupper($record->status) }}
    </div>
    <button type="button" onclick="window.print()">Print Certificate &amp; Packing Slip</button>
  </div>

  <section class="sheet certificate">
    <p class="eyebrow">Youth Entrepreneurship Resource Hub · Kenya</p>
    <h1 class="cert-title">Certificate of Completion</h1>
    <p style="margin:0;font-size:15px;color:#475569;">This certificate is proudly presented to</p>
    <h2 class="cert-recipient">{{ $record->recipient_name }}</h2>
    <p style="margin:0;font-size:15px;color:#475569;">for successfully completing all modules and assessments in</p>
    <p class="cert-course">{{ $record->course_title ?? 'YERH Entrepreneurship Course' }}</p>
    <div class="cert-meta">
      <span>Issued: {{ $record->issued_at ? \Illuminate\Support\Carbon::parse($record->issued_at)->format('j F Y') : now()->format('j F Y') }}</span>
      <span>Verification ID: {{ $record->certificate_id ?? 'PENDING-ISSUE' }}</span>
    </div>
  </section>

  <section class="sheet packing-slip">
    <h2>Physical Certificate Packing &amp; Courier Slip (5–7 Business Days)</h2>
    <dl class="slip-grid">
      <div>
        <dt>Recipient Name</dt>
        <dd>{{ $record->recipient_name }}</dd>
      </div>
      <div>
        <dt>Phone Number</dt>
        <dd>{{ $record->phone }}</dd>
      </div>
      <div>
        <dt>Account Email</dt>
        <dd>{{ $record->learner_email }}</dd>
      </div>
      <div>
        <dt>Course Completed</dt>
        <dd>{{ $record->course_title ?? 'YERH Course' }}</dd>
      </div>
      <div>
        <dt>County &amp; Town / City</dt>
        <dd>{{ $record->town_city }}, {{ $record->county }}</dd>
      </div>
      <div>
        <dt>Postal Code</dt>
        <dd>{{ $record->postal_code ?: '—' }}</dd>
      </div>
      <div style="grid-column: 1 / -1;">
        <dt>Delivery Address / Pickup Location</dt>
        <dd>{{ $record->delivery_address }}</dd>
      </div>
      @if ($record->delivery_notes)
      <div style="grid-column: 1 / -1;">
        <dt>Learner Delivery Instructions</dt>
        <dd>{{ $record->delivery_notes }}</dd>
      </div>
      @endif
      <div>
        <dt>Courier / Rider</dt>
        <dd>{{ $record->courier_name ?: 'To be assigned' }}</dd>
      </div>
      <div>
        <dt>Tracking / Waybill Ref</dt>
        <dd>{{ $record->tracking_number ?: 'To be assigned' }}</dd>
      </div>
    </dl>
    <div class="checklist">
      <strong>Fulfilment Checklist:</strong><br>
      [ &nbsp; ] Printed on 250gsm A4 certificate stock &amp; signed / stamped<br>
      [ &nbsp; ] Placed in protective sleeve / hardboard envelope<br>
      [ &nbsp; ] Waybill attached &amp; status updated to <strong>Dispatched</strong> in YERH Admin
    </div>
  </section>
</body>
</html>
