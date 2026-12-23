<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>SMPP Testing Console</title>
  <link rel="icon" type="image/jpeg" href="/logo.jpg" />
  <style>
    :root {
      --bg: #0f172a;
      --panel: #1e293b;
      --panel-alt: #020617;
      --border: #334155;
      --text: #e2e8f0;
      --muted: #94a3b8;
      --accent: #38bdf8;
      --ok: #22c55e;
      --err: #ef4444;
      --warn: #f59e0b;
    }

    [data-theme="light"] {
      --bg: #f1f5f9;
      --panel: #ffffff;
      --panel-alt: #f8fafc;
      --border: #cbd5e1;
      --text: #0f172a;
      --muted: #475569;
      --accent: #0284c7;
      --ok: #16a34a;
      --err: #dc2626;
      --warn: #d97706;
    }

    [data-theme="light"] .alert-box.ok {
      background: #dcfce7;
      color: #14532d;
    }

    [data-theme="light"] .alert-box.err {
      background: #fee2e2;
      color: #7f1d1d;
    }

    [data-theme="light"] .alert-box.info {
      background: #e0f2fe;
      color: #0c4a6e;
    }

    [data-theme="light"] .tab-count {
      background: #e2e8f0;
      color: #0f172a;
    }

    [data-theme="light"] .tab-btn {
      color: var(--muted);
      background: transparent;
    }

    [data-theme="light"] .tab-btn:hover {
      color: var(--text);
      background: rgba(2, 132, 199, 0.06);
    }

    [data-theme="light"] .tab-btn.active {
      color: var(--accent);
      background: rgba(2, 132, 199, 0.08);
    }

    [data-theme="light"] button.secondary {
      background: #e2e8f0;
      color: #0f172a;
    }

    [data-theme="light"] button:not(.tab-btn):not(.secondary):not(.danger):not(.ok):not(.alert-close) {
      color: #ffffff;
    }

    * {
      scrollbar-width: thin;
      scrollbar-color: var(--border) var(--panel-alt);
    }

    *::-webkit-scrollbar {
      width: 6px;
      height: 6px;
    }

    *::-webkit-scrollbar-track {
      background: var(--panel-alt);
    }

    *::-webkit-scrollbar-thumb {
      background: var(--border);
      border-radius: 999px;
    }

    *::-webkit-scrollbar-thumb:hover {
      background: var(--accent);
    }

    .theme-switch {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      cursor: pointer;
      user-select: none;
      font-size: 0.82rem;
      color: var(--muted);
      margin: 0;
    }

    .theme-switch input {
      position: absolute;
      opacity: 0;
      width: 0;
      height: 0;
    }

    .theme-slider {
      position: relative;
      width: 42px;
      height: 22px;
      background: #334155;
      border-radius: 999px;
      transition: background 0.2s;
      border: 1px solid var(--border);
    }

    .theme-slider::after {
      content: "";
      position: absolute;
      top: 2px;
      left: 2px;
      width: 16px;
      height: 16px;
      border-radius: 50%;
      background: var(--accent);
      transition: transform 0.2s;
    }

    .theme-switch input:checked+.theme-slider {
      background: #cbd5e1;
    }

    .theme-switch input:checked+.theme-slider::after {
      transform: translateX(20px);
      background: #0284c7;
    }

    * {
      box-sizing: border-box;
    }

    html,
    body {
      margin: 0;
      padding: 0;
      max-width: 100%;
      overflow-x: hidden;
      font-family: system-ui, -apple-system, sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.5;
    }

    header {
      background: var(--panel-alt);
      border-bottom: 1px solid var(--border);
      padding: 0.9rem 1.25rem;
      display: flex;
      flex-wrap: wrap;
      gap: 0.75rem;
      justify-content: space-between;
      align-items: center;
    }

    header h1 {
      margin: 0;
      font-size: 1.1rem;
      color: var(--accent);
    }

    .header-actions {
      display: flex;
      gap: 0.5rem;
      align-items: center;
    }

    .tabs-bar {
      background: var(--panel-alt);
      border-bottom: 1px solid var(--border);
      padding: 0 1.25rem;
      display: flex;
      gap: 0.25rem;
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
    }

    .tab-btn {
      background: transparent;
      color: var(--muted);
      border: none;
      border-bottom: 2px solid transparent;
      border-radius: 0;
      padding: 0.75rem 1rem;
      font-size: 0.9rem;
      font-weight: 600;
      cursor: pointer;
      white-space: nowrap;
      transition: color 0.15s, border-color 0.15s, background 0.15s;
    }

    .tab-btn:hover {
      color: var(--text);
      background: rgba(56, 189, 248, 0.06);
    }

    .tab-btn.active {
      color: var(--accent);
      border-bottom-color: var(--accent);
      background: rgba(56, 189, 248, 0.08);
    }

    .tab-count {
      display: inline-block;
      margin-left: 0.35rem;
      padding: 0.05rem 0.4rem;
      border-radius: 999px;
      font-size: 0.72rem;
      background: #334155;
      color: var(--text);
    }

    main {
      width: 100%;
      max-width: 1200px;
      margin: 1.25rem auto;
      padding: 0 1rem 2rem;
    }

    .tab-panel {
      display: none;
      gap: 1.25rem;
      flex-direction: column;
    }

    .tab-panel.active {
      display: flex;
    }

    .card {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 1.15rem;
      width: 100%;
      min-width: 0;
    }

    .card h2 {
      margin: 0 0 0.9rem;
      font-size: 1rem;
      border-bottom: 1px solid var(--border);
      padding-bottom: 0.5rem;
    }

    .card h3 {
      margin: 1.25rem 0 0.5rem;
      font-size: 0.9rem;
      color: var(--muted);
    }

    .grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
      gap: 0.75rem;
    }

    .grid>div {
      min-width: 0;
    }

    label {
      display: block;
      font-size: 0.8rem;
      color: var(--muted);
      margin-bottom: 0.25rem;
    }

    input,
    select,
    textarea {
      width: 100%;
      max-width: 100%;
      padding: 0.5rem 0.65rem;
      border-radius: 6px;
      border: 1px solid var(--border);
      background: var(--bg);
      color: var(--text);
      font-size: 0.9rem;
    }

    input[readonly] {
      opacity: 0.75;
      cursor: not-allowed;
    }

    button {
      background: var(--accent);
      color: #020617;
      border: none;
      border-radius: 6px;
      padding: 0.5rem 0.9rem;
      font-weight: 600;
      cursor: pointer;
      font-size: 0.85rem;
    }

    button.secondary {
      background: #334155;
      color: var(--text);
    }

    button.danger {
      background: var(--err);
      color: #fff;
    }

    button.ok {
      background: var(--ok);
      color: #020617;
    }

    button:disabled {
      opacity: 0.55;
      cursor: not-allowed;
    }

    .alert-box {
      position: fixed;
      top: 1rem;
      right: 1rem;
      z-index: 1000;
      max-width: 420px;
      padding: 0.75rem 1rem;
      border-radius: 8px;
      border: 1px solid var(--border);
      background: var(--panel);
      color: var(--text);
      font-size: 0.88rem;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.45);
      display: none;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
    }

    .alert-box.show {
      display: flex;
    }

    .alert-box.ok {
      border-color: var(--ok);
      background: #0f291e;
      color: #bbf7d0;
    }

    .alert-box.err {
      border-color: var(--err);
      background: #2c1215;
      color: #fecaca;
    }

    .alert-box.info {
      border-color: var(--accent);
      background: #0c2336;
      color: #bae6fd;
    }

    .alert-close {
      background: transparent;
      color: inherit;
      padding: 0 0.35rem;
      font-size: 1rem;
      line-height: 1;
    }

    .spinner {
      display: inline-block;
      width: 12px;
      height: 12px;
      border: 2px solid currentColor;
      border-right-color: transparent;
      border-radius: 50%;
      animation: spin 0.7s linear infinite;
      vertical-align: -2px;
      margin-right: 0.35rem;
    }

    @keyframes spin {
      to {
        transform: rotate(360deg);
      }
    }

    .table-wrap {
      width: 100%;
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
    }

    table {
      width: 100%;
      border-collapse: collapse;
      font-size: 0.85rem;
      min-width: 680px;
    }

    th,
    td {
      text-align: left;
      padding: 0.55rem 0.5rem;
      border-bottom: 1px solid var(--border);
      white-space: nowrap;
    }

    th {
      color: var(--muted);
      font-weight: 600;
    }

    .badge {
      display: inline-block;
      padding: 0.15rem 0.45rem;
      border-radius: 4px;
      font-size: 0.75rem;
      font-weight: 600;
    }

    .badge-ok {
      background: rgba(34, 197, 94, 0.2);
      color: var(--ok);
    }

    .badge-err {
      background: rgba(239, 68, 68, 0.2);
      color: var(--err);
    }

    .badge-warn {
      background: rgba(245, 158, 11, 0.2);
      color: var(--warn);
    }

    pre {
      background: var(--panel-alt);
      border: 1px solid var(--border);
      border-radius: 6px;
      padding: 0.75rem;
      overflow-x: auto;
      font-size: 0.8rem;
      max-height: 360px;
      white-space: pre-wrap;
      word-break: break-word;
    }

    .row-actions {
      display: flex;
      gap: 0.4rem;
      flex-wrap: wrap;
      align-items: center;
    }

    @media (max-width: 640px) {
      header {
        padding: 0.75rem 1rem;
      }

      header h1 {
        font-size: 0.98rem;
      }

      .tabs-bar {
        padding: 0 0.5rem;
      }

      .tab-btn {
        padding: 0.65rem 0.75rem;
        font-size: 0.82rem;
      }

      main {
        padding: 0 0.65rem 1.5rem;
        margin-top: 0.9rem;
      }

      .card {
        padding: 0.9rem;
      }

      .grid {
        grid-template-columns: 1fr;
      }
    }

    /* Unified Date & Time Picker (AM/PM) */
    .sdt-wrap {
      position: relative;
    }

    .sdt-wrap input {
      cursor: pointer;
    }

    .sdt-popup {
      display: none;
      position: absolute;
      top: calc(100% + 6px);
      left: 0;
      z-index: 60;
      width: 290px;
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 10px;
      box-shadow: 0 12px 30px rgba(0, 0, 0, 0.35);
      padding: 0.85rem;
      user-select: none;
    }

    .sdt-popup.open {
      display: block;
    }

    .sdt-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 0.65rem;
      font-weight: 600;
      font-size: 0.9rem;
      color: var(--text);
    }

    .sdt-nav-btn {
      background: transparent;
      border: 1px solid var(--border);
      color: var(--text);
      width: 28px;
      height: 28px;
      padding: 0;
      border-radius: 6px;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.95rem;
    }

    .sdt-nav-btn:hover {
      border-color: var(--accent);
      color: var(--accent);
    }

    .sdt-weekdays,
    .sdt-days {
      display: grid;
      grid-template-columns: repeat(7, 1fr);
      text-align: center;
      gap: 2px;
    }

    .sdt-weekdays span {
      font-size: 0.75rem;
      font-weight: 600;
      color: var(--muted);
      padding: 0.25rem 0;
    }

    .sdt-day {
      background: transparent;
      border: none;
      color: var(--text);
      font-size: 0.82rem;
      height: 32px;
      width: 32px;
      margin: 0 auto;
      padding: 0;
      border-radius: 50%;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }

    .sdt-day:hover {
      background: rgba(56, 189, 248, 0.16);
    }

    .sdt-day.muted {
      color: var(--muted);
      opacity: 0.45;
    }

    .sdt-day.selected {
      background: var(--accent);
      color: #0b1120;
      font-weight: 700;
    }

    .sdt-time-row {
      margin-top: 0.75rem;
      padding-top: 0.75rem;
      border-top: 1px solid var(--border);
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.55rem;
    }

    .sdt-spin {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 0.2rem;
      min-width: 42px;
    }

    .sdt-spin button {
      background: transparent;
      border: none;
      color: var(--muted);
      cursor: pointer;
      padding: 0.15rem 0.45rem;
      font-size: 0.85rem;
      line-height: 1;
      border-radius: 4px;
    }

    .sdt-spin button:hover {
      color: var(--accent);
      background: rgba(56, 189, 248, 0.12);
    }

    .sdt-spin span {
      font-size: 0.95rem;
      font-weight: 600;
      color: var(--text);
      min-width: 28px;
      text-align: center;
    }

    .sdt-colon {
      font-weight: 700;
      color: var(--muted);
      font-size: 1rem;
    }

    .sdt-footer {
      margin-top: 0.7rem;
      padding-top: 0.55rem;
      border-top: 1px solid var(--border);
      display: flex;
      justify-content: space-between;
      gap: 0.5rem;
    }

    .sdt-footer button {
      padding: 0.32rem 0.75rem;
      font-size: 0.78rem;
      border-radius: 6px;
    }
  </style>
  <style>
    .modal-backdrop {
      position: fixed;
      inset: 0;
      background: rgba(2, 6, 23, 0.78);
      z-index: 1100;
      display: none;
      align-items: center;
      justify-content: center;
      padding: 1rem;
    }

    .modal-backdrop.show {
      display: flex;
    }

    .modal-card {
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 8px;
      width: 100%;
      max-width: 780px;
      max-height: 90vh;
      display: flex;
      flex-direction: column;
      padding: 1.15rem 1.35rem;
      gap: 0.75rem;
    }

    #pduModal .modal-card {
      max-width: 1080px;
      max-height: 92vh;
    }

    .modal-head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      border-bottom: 1px solid var(--border);
      padding-bottom: 0.5rem;
    }

    .modal-head h3 {
      margin: 0;
      font-size: 1rem;
      color: var(--accent);
    }

    .pdu-box {
      width: 360px;
      max-width: 100%;
      height: 110px;
      background: var(--panel-alt);
      border: 1px solid var(--border);
      border-radius: 6px;
      color: var(--text);
      font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
      font-size: 0.78rem;
      line-height: 1.35;
      padding: 0.55rem 0.65rem;
      resize: none;
      overflow-y: auto;
      scrollbar-width: none;
      -ms-overflow-style: none;
      cursor: default;
      opacity: 1;
    }

    .pdu-box::-webkit-scrollbar,
    #pduModalCards::-webkit-scrollbar,
    #pduModalCards pre::-webkit-scrollbar {
      display: none;
    }

    #pduModalCards,
    #pduModalCards pre {
      scrollbar-width: none;
      -ms-overflow-style: none;
    }
  </style>
</head>

<body>
  <div id="alertBox" class="alert-box" role="alert">
    <span id="alertText"></span>
    <button class="alert-close" onclick="hideAlert()" aria-label="Close">&times;</button>
  </div>

  <div id="pduModal" class="modal-backdrop" onclick="if (event.target === this) closePduModal()">
    <div class="modal-card">
      <div class="modal-head">
        <h3 id="pduModalTitle">SMPP Payload Details</h3>
        <div class="row-actions">
          <button class="secondary" onclick="copyModalPdu()">Copy JSON</button>
          <button class="danger" onclick="closePduModal()">Close</button>
        </div>
      </div>
      <div id="pduModalCards" style="overflow-y: auto; max-height: 78vh; display: grid; gap: 0.75rem;"></div>
      <pre id="pduModalBody" style="display: none;"></pre>
    </div>
  </div>

  <header>
    <div style="display: flex; align-items: center; gap: 0.65rem;">
      <img src="/logo-iotivity.jpg" alt="IoTivity"
        style="height: 32px; width: auto; border-radius: 6px; object-fit: contain;" />
      <h1>SMPP Console</h1>
    </div>
    <div class="header-actions">
      <label class="theme-switch" title="Toggle Dark / Light Theme">
        <span id="themeLabel">Dark</span>
        <input id="themeToggleInput" type="checkbox" onchange="toggleTheme()" />
        <span class="theme-slider"></span>
      </label>
      <button id="refreshAllBtn" class="secondary" onclick="refreshAll(this)">Refresh All</button>
      @auth
        <form method="POST" action="{{ route('logout') }}" style="margin: 0; display: inline-flex; align-items: center; gap: 0.45rem;">
          @csrf
          <span style="font-size: 0.78rem; color: var(--muted);">{{ auth()->user()->email }}</span>
          <button type="submit" class="danger" style="padding: 0.38rem 0.75rem;">Logout</button>
        </form>
      @endauth
    </div>
  </header>

  <nav class="tabs-bar" role="tablist" aria-label="SMPP Testing Sections">
    <button class="tab-btn active" data-tab="connectors" onclick="switchTab('connectors')">
      Connectors <span class="tab-count" id="connectorsCount">0</span>
    </button>
    <button class="tab-btn" data-tab="test" onclick="switchTab('test')">
      Connection &amp; Bind Test
    </button>
    <button class="tab-btn" data-tab="sms" onclick="switchTab('sms')">
      Send SMS &amp; DLR <span class="tab-count" id="smsCount">0</span>
    </button>
    <button class="tab-btn" data-tab="logs" onclick="switchTab('logs')">
      Connection Logs
    </button>
    <button class="tab-btn" data-tab="pdus" onclick="switchTab('pdus')">
      SMPP Payloads <span class="tab-count" id="pduCount">0</span>
    </button>
    <button class="tab-btn" data-tab="docs" onclick="switchTab('docs')">
      Docs &amp; Guide
    </button>
  </nav>

  <main>
    <!-- Tab 1: Connectors -->
    <section id="tab-connectors" class="tab-panel active">
      <div class="card">
        <h2 id="connectorFormTitle">Configure Third-Party SMPP Connector (smppccm)</h2>
        <form id="connectorForm" onsubmit="saveConnector(event)">
          <div class="grid">
            <div><label>Connection ID *</label><input id="cCid" name="cid" placeholder="airtel_prod" required /></div>
            <div><label>Provider Name *</label><input id="cProvider" name="provider_name" placeholder="Airtel"
                required /></div>
            <div><label>SMSC Host / IP *</label><input id="cHost" name="host" placeholder="smpp.provider.com"
                required /></div>
            <div><label>SMSC Port *</label><input id="cPort" name="port" type="number" value="2002" required /></div>
            <div><label>System ID / Username *</label><input id="cUser" name="username" required /></div>
            <div><label>Password <span id="pwdReqMark">*</span></label><input id="cPass" name="password" type="password"
                required /></div>
            <div><label>System Type</label><input id="cSystype" name="systype" placeholder="optional" /></div>
            <div><label>Default Sender ID</label><input id="cSender" name="default_sender_id"
                placeholder="e.g. BUZTES" /></div>
            <div>
              <label>Bind Mode</label>
              <select id="cBind" name="bind_mode">
                <option value="TRX">TRX (Transceiver)</option>
                <option value="TX">TX (Transmitter)</option>
                <option value="RX">RX (Receiver)</option>
              </select>
            </div>
            <div><label>Submit Throughput</label><input id="cThroughput" name="submit_throughput" type="number"
                value="10" /></div>
            <div><label>Timeout (sec)</label><input id="cTimeout" name="bind_timeout" type="number" value="30" /></div>
          </div>
          <div class="row-actions" style="margin-top: 0.9rem;">
            <button id="saveConnectorBtn" type="submit">Save Connector</button>
            <button id="cancelEditBtn" type="button" class="secondary" style="display: none;"
              onclick="cancelEdit()">Cancel Edit</button>
          </div>
        </form>
      </div>

      <div class="card">
        <h2>Configured SMPP Connectors</h2>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>CID</th>
                <th>Provider</th>
                <th>SMSC</th>
                <th>User</th>
                <th>Sender ID</th>
                <th>Mode</th>
                <th>Service</th>
                <th>Session</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody id="connectorsBody"></tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- Tab 2: TCP & SMPP Bind Test -->
    <section id="tab-test" class="tab-panel">
      <div class="card">
        <h2>TCP Connectivity &amp; SMPP Bind Test</h2>
        <div class="grid">
          <div><label>Host / IP</label><input id="testHost" placeholder="smpp.provider.com" /></div>
          <div><label>Port</label><input id="testPort" type="number" value="2775" /></div>
          <div><label>Username (for Direct Bind)</label><input id="testUser" /></div>
          <div><label>Password (for Direct Bind)</label><input id="testPass" type="password" /></div>
          <div>
            <label>Bind Mode</label>
            <select id="testBind">
              <option value="TRX">TRX</option>
              <option value="TX">TX</option>
              <option value="RX">RX</option>
            </select>
          </div>
        </div>
        <div class="row-actions" style="margin-top: 0.9rem;">
          <button onclick="runTcpTest(this)">Test TCP Connectivity</button>
          <button class="ok" onclick="runDirectBindTest(this)">Test SMPP Bind (Direct)</button>
        </div>
        <pre id="testOutput">Run a TCP or SMPP Bind test to inspect results...</pre>
      </div>
    </section>

    <!-- Tab 3: Send SMS & DLR Monitor -->
    <section id="tab-sms" class="tab-panel">
      <div class="card">
        <h2>Send Test SMS &amp; Monitor Delivery Receipts (DLR)</h2>
        <form onsubmit="sendSms(event)">
          <div class="grid">
            <div>
              <label>SMPP Connection *</label>
              <select id="smsCid" onchange="syncDefaultSender()" required></select>
            </div>
            <div><label>Sender ID *</label><input id="smsSender" placeholder="Set in Connector" readonly required />
            </div>
            <div><label>Recipient Mobile *</label><input id="smsTo" placeholder="919876543210" required /></div>
          </div>
          <div class="grid" style="margin-top: 0.75rem;">
            <div>
              <label>Schedule Delivery Time (IST, optional)</label>
              <div class="sdt-wrap" id="sdtWrap">
                <input id="smsSdt" type="text" readonly placeholder="Select Date & Time (optional)" />
                <div class="sdt-popup" id="sdtPopup">
                  <div class="sdt-header">
                    <button type="button" class="sdt-nav-btn" id="sdtPrevMonth" title="Previous Month">&lsaquo;</button>
                    <span id="sdtMonthLabel"></span>
                    <button type="button" class="sdt-nav-btn" id="sdtNextMonth" title="Next Month">&rsaquo;</button>
                  </div>
                  <div class="sdt-weekdays">
                    <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                  </div>
                  <div class="sdt-days" id="sdtDays"></div>
                  <div class="sdt-time-row">
                    <div class="sdt-spin">
                      <button type="button" data-sdt-adj="hour:1" title="Increase Hour">&#9650;</button>
                      <span id="sdtHourVal">12</span>
                      <button type="button" data-sdt-adj="hour:-1" title="Decrease Hour">&#9660;</button>
                    </div>
                    <span class="sdt-colon">:</span>
                    <div class="sdt-spin">
                      <button type="button" data-sdt-adj="min:1" title="Increase Minute">&#9650;</button>
                      <span id="sdtMinVal">00</span>
                      <button type="button" data-sdt-adj="min:-1" title="Decrease Minute">&#9660;</button>
                    </div>
                    <span class="sdt-colon">:</span>
                    <div class="sdt-spin">
                      <button type="button" data-sdt-adj="ampm:1" title="Toggle AM/PM">&#9650;</button>
                      <span id="sdtAmPmVal">AM</span>
                      <button type="button" data-sdt-adj="ampm:-1" title="Toggle AM/PM">&#9660;</button>
                    </div>
                  </div>
                  <div class="sdt-footer">
                    <button type="button" class="btn-secondary" id="sdtClearBtn">Clear</button>
                    <button type="button" id="sdtDoneBtn">Done</button>
                  </div>
                </div>
              </div>
            </div>
            <div>
              <label>Validity Period (Minutes, optional)</label>
              <input id="smsValidityPeriod" type="number" min="1" placeholder="e.g. 1440 (24 hrs)" />
            </div>
          </div>
          <div style="margin-top: 0.75rem;">
            <label>Message Content *</label>
            <textarea id="smsContent" rows="2" placeholder="Test SMS" required></textarea>
          </div>
          <div style="margin-top: 0.75rem;">
            <button id="sendSmsBtn" type="submit">Send Test SMS</button>
          </div>
        </form>
        <pre id="smsOutput" style="margin-top: 0.75rem;">No SMS sent in this session yet.</pre>

        <h3>SMS &amp; DLR History</h3>
        <div class="row-actions" style="margin-bottom: 0.75rem;">
          <div>
            <label style="margin-bottom: 0.15rem;">From Date</label>
            <input id="smsDateFrom" type="date" style="width: auto;" onchange="loadSmsHistory(1)" />
          </div>
          <div>
            <label style="margin-bottom: 0.15rem;">To Date</label>
            <input id="smsDateTo" type="date" style="width: auto;" onchange="loadSmsHistory(1)" />
          </div>
          <div style="align-self: flex-end;">
            <button type="button" class="secondary" onclick="loadSmsHistory(1, this)">Filter</button>
          </div>
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Message ID</th>
                <th>CID</th>
                <th>SMSC</th>
                <th>Sender</th>
                <th>Recipient</th>
                <th>Message</th>
                <th>Submit</th>
                <th>DLR Status</th>
                <th>Err</th>
                <th>Submitted (IST)</th>
                <th>Delivered (IST)</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody id="smsHistoryBody"></tbody>
          </table>
        </div>
        <div id="smsPagination" class="row-actions" style="margin-top: 0.75rem; justify-content: space-between;"></div>
      </div>
    </section>

    <!-- Tab 4: Connection Logs -->
    <section id="tab-logs" class="tab-panel">
      <div class="card">
        <h2>Connection &amp; Error Logs (Credentials Redacted)</h2>
        <div class="row-actions">
          <select id="logCid" style="max-width: 220px;" onchange="loadLogs()">
            <option value="">All Logs</option>
          </select>
          <select id="logCat" style="max-width: 220px;" onchange="renderLogs()">
            <option value="all">All Lines</option>
            <option value="tcp_errors">TCP Errors</option>
            <option value="auth_bind_failures">Auth / Bind Failures</option>
            <option value="disconnects">Disconnects</option>
            <option value="submit_errors">Submit Errors</option>
            <option value="dlr_events">DLR Events</option>
          </select>
          <button class="secondary" onclick="loadLogs(this)">Reload Logs</button>
        </div>
        <pre id="logsOutput" style="margin-top: 0.75rem;"></pre>
      </div>
    </section>

    <!-- Tab: SMPP Payloads (JSON) -->
    <section id="tab-pdus" class="tab-panel">
      <div class="card">
        <h2>SMPP Payloads &amp; Responses (Stored as JSON in MySQL <code>smpp_pdu_logs</code>)</h2>
        <div class="row-actions">
          <select id="pduCid" style="max-width: 220px;" onchange="loadPduLogs(null, 1)">
            <option value="">All Connectors</option>
          </select>
          <select id="pduCmd" style="max-width: 220px;" onchange="loadPduLogs(null, 1)">
            <option value="">All Commands</option>
            <option value="bind">bind / bind_resp</option>
            <option value="unbind">unbind / unbind_resp</option>
            <option value="submit_sm">submit_sm / submit_sm_resp</option>
            <option value="deliver_sm">deliver_sm / deliver_sm_resp</option>
          </select>
          <input id="pduFrom" type="date" style="width: auto;" onchange="loadPduLogs(null, 1)" title="From Date" />
          <input id="pduTo" type="date" style="width: auto;" onchange="loadPduLogs(null, 1)" title="To Date" />
          <button class="secondary" onclick="loadPduLogs(this, 1)">Reload Payloads</button>
        </div>
        <div class="table-wrap" style="margin-top: 0.75rem;">
          <table>
            <thead>
              <tr>
                <th>Time (IST)</th>
                <th>CID</th>
                <th>Direction</th>
                <th>Command</th>
                <th>Seq</th>
                <th>Status</th>
                <th>Payload (JSON)</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody id="pduLogsBody"></tbody>
          </table>
        </div>
        <div id="pduPagination" class="row-actions" style="margin-top: 0.75rem; justify-content: space-between;"></div>
      </div>
    </section>

    <!-- Tab 6: Documentation & Guide -->
    <section id="tab-docs" class="tab-panel">
      <div class="card">
        <h2>Architecture &amp; Ports</h2>
        <pre>Browser (http://127.0.0.1:8090 or https://smpp.iotivity.in)
   |
   v
smpp_ui (PHP 8.4 / Laravel + Apache :80, DLR Webhook /api/dlr)
   |  JCLI (:8990) &amp; HTTP API (:1401) [internal only]
   v
SMPP Gateway (Redis + RabbitMQ)  ---&gt;  MySQL 8.0 (127.0.0.1:8092)
   |  SMPP v3.4 Client Bind (TRX / TX / RX)        ^
   v                                               |
Third-Party SMSC (Provider IP:Port)       phpMyAdmin (http://127.0.0.1:8091)</pre>
        <p style="color: var(--muted); font-size: 0.88rem; margin-bottom: 0;">
          The gateway operates strictly as an <strong>SMPP Client</strong> connecting outbound to your SMS provider.
          Provider passwords are encrypted with Laravel's <code>APP_KEY</code> in MySQL
          <code>providers.password_enc</code>
          (never logged or exposed in the UI). External host ports: <code>8090</code> (Web UI), <code>8091</code>
          (phpMyAdmin),
          and <code>8092</code> (MySQL).
        </p>
      </div>

      <div class="card">
        <h2>Step-by-Step Testing Workflow</h2>
        <ol style="padding-left: 1.25rem; margin: 0; font-size: 0.9rem; display: grid; gap: 0.5rem;">
          <li><strong>Add / Edit Connector (Connectors tab):</strong> Click <strong>+ Add Connector</strong> to open the
            modal and enter Connection ID, Provider Name, SMSC Host/IP, Port, System ID/Username, Password, Default
            Sender ID, and Bind Mode (<code>TRX</code>, <code>TX</code>, or <code>RX</code>). Use <strong>Edit</strong>
            to update anytime.</li>
          <li><strong>Test TCP &amp; Bind (Connectors / Connection &amp; Bind Test tab):</strong> Click <strong>Test
              Bind</strong> on a saved connector (automatically restores it if needed), or run <strong>Test TCP
              Connectivity</strong> and <strong>Test SMPP Bind (Direct)</strong> for ad-hoc probes until
            <code>BOUND_TRX</code>.</li>
          <li><strong>Send Test SMS &amp; Monitor DLR (Send SMS &amp; DLR tab):</strong> Click <strong>+ Send Test
              SMS</strong>, select the bound connector (Sender ID auto-fills read-only from
            <code>Default Sender ID</code>), enter Recipient Mobile and Message Content, and submit. Filter by date
            range (current month by default), paginate, or click <strong>Payloads</strong> on any SMS row to inspect its
            separate <code>submit_sm</code> / <code>submit_sm_resp</code> / <code>deliver_sm</code> /
            <code>deliver_sm_resp</code> JSON cards.</li>
          <li><strong>Inspect Logs &amp; Payloads (Connection Logs &amp; SMPP Payloads tabs):</strong> View redacted
            gateway logs (<code>default-*.log</code>, <code>messages.log</code>, <code>dlr-thrower.log</code>,
            <code>http-api.log</code>) or inspect all stored JSON PDUs in <code>smpp_pdu_logs</code>
            (<code>enquire_link</code> excluded) with <strong>Show Log</strong> and <strong>Copy</strong>.</li>
        </ol>
      </div>

      <div class="card">
        <h2>Common Status &amp; Error Reference</h2>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Code / Status</th>
                <th>Layer</th>
                <th>Meaning &amp; Action</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td><span class="badge badge-ok">BOUND_TRX</span></td>
                <td>SMPP</td>
                <td>Connected and authenticated in Transceiver mode (ready to send &amp; receive DLRs).</td>
              </tr>
              <tr>
                <td><span class="badge badge-ok">ESME_ROK</span></td>
                <td>SMPP</td>
                <td>Bind or <code>submit_sm</code> accepted by the provider SMSC.</td>
              </tr>
              <tr>
                <td><span class="badge badge-err">Errno 111 (Connection refused)</span></td>
                <td>TCP</td>
                <td>Port is closed or your public IP is not whitelisted on the provider's firewall.</td>
              </tr>
              <tr>
                <td><span class="badge badge-err">TCP timed out</span></td>
                <td>TCP</td>
                <td>Firewall is dropping packets or host/port is unreachable.</td>
              </tr>
              <tr>
                <td><span class="badge badge-err">ESME_RINVPASWD / RINVSYSID</span></td>
                <td>SMPP</td>
                <td>TCP succeeded, but System ID (username) or Password is incorrect.</td>
              </tr>
              <tr>
                <td><span class="badge badge-warn">ESME_RBINDFAIL</span></td>
                <td>SMPP</td>
                <td>Bind rejected (e.g., max concurrent binds exceeded, account inactive, or IP restriction).</td>
              </tr>
              <tr>
                <td><span class="badge badge-ok">DELIVRD (err: 000)</span></td>
                <td>DLR</td>
                <td>Message delivered to the recipient handset.</td>
              </tr>
              <tr>
                <td><span class="badge badge-err">REJECTD / UNDELIV</span></td>
                <td>DLR</td>
                <td>Carrier rejected or failed to deliver (check DLT template/sender ID or recipient number).</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <h2>Docker &amp; Laravel Artisan CLI Commands</h2>
        <pre># Start all services (MySQL, phpMyAdmin, SMPP Gateway, Redis, RabbitMQ, Laravel UI)
docker compose up -d

# Check container health
docker compose ps

# Run Laravel Artisan CLI inside the container
docker compose exec smpp_ui php artisan smpp:cli list
docker compose exec smpp_ui php artisan smpp:cli test-tcp --host=115.112.247.26 --port=2002
docker compose exec smpp_ui php artisan smpp:cli test-bind --cid=IOTIV_140
docker compose exec smpp_ui php artisan smpp:cli send --cid=IOTIV_140 --sender=BUZTES --to=919876543210 --content="Test SMS"
docker compose exec smpp_ui php artisan smpp:cli history</pre>
      </div>
    </section>
  </main>

  <script>
    let lastLogs = { lines: [], categorized: {} };
    let connectorsCache = {};
    let connectorsLoaded = false;
    let editingCid = null;
    let alertTimer = null;
    let activeTab = 'connectors';
    let smsPage = 1;
    let smsPerPage = 15;
    let pduPage = 1;
    let pduPerPage = 15;

    function applyTheme(theme) {
      document.documentElement.setAttribute('data-theme', theme);
      localStorage.setItem('smpp_theme', theme);
      const input = document.getElementById('themeToggleInput');
      const label = document.getElementById('themeLabel');
      if (input) input.checked = theme === 'light';
      if (label) label.textContent = theme === 'light' ? 'Light' : 'Dark';
    }

    function toggleTheme() {
      const current = document.documentElement.getAttribute('data-theme') || 'dark';
      applyTheme(current === 'dark' ? 'light' : 'dark');
    }

    applyTheme(localStorage.getItem('smpp_theme') || 'dark');

    function showAlert(message, type = 'info') {
      const box = document.getElementById('alertBox');
      const text = document.getElementById('alertText');
      box.className = `alert-box show ${type}`;
      text.textContent = message;
      clearTimeout(alertTimer);
      alertTimer = setTimeout(hideAlert, 4500);
    }

    function hideAlert() {
      document.getElementById('alertBox').classList.remove('show');
    }

    async function withButtonLoading(btn, loadingText, fn) {
      if (!btn) return fn();
      const origHtml = btn.innerHTML;
      btn.disabled = true;
      btn.innerHTML = `<span class="spinner"></span>${loadingText}`;
      try {
        return await fn();
      } finally {
        btn.disabled = false;
        btn.innerHTML = origHtml;
      }
    }

    function switchTab(tabName) {
      activeTab = tabName;
      document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.tab === tabName);
      });
      document.querySelectorAll('.tab-panel').forEach(panel => {
        panel.classList.toggle('active', panel.id === 'tab-' + tabName);
      });
      history.replaceState(null, '', '#' + tabName);
      loadTabData(tabName);
    }

    async function ensureConnectorsLoaded() {
      if (!connectorsLoaded) {
        await loadConnectors();
      }
    }

    async function loadTabData(tabName, btn = null) {
      if (tabName === 'connectors') {
        await loadConnectors();
      } else if (tabName === 'test') {
        await ensureConnectorsLoaded();
      } else if (tabName === 'sms') {
        await ensureConnectorsLoaded();
        await loadSmsHistory(smsPage);
      } else if (tabName === 'logs') {
        await ensureConnectorsLoaded();
        await loadLogs(btn);
      } else if (tabName === 'pdus') {
        await ensureConnectorsLoaded();
        await loadPduLogs(btn, pduPage);
      }
    }

    async function api(url, opts = {}) {
      const res = await fetch(url, {
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        ...opts,
      });
      if (res.status === 401) {
        window.location.href = '/login';
        throw new Error('Session expired. Redirecting to login...');
      }
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || data.message || 'Request failed');
      return data;
    }

    function editConnector(cid) {
      const c = connectorsCache[cid];
      if (!c) return;
      editingCid = cid;
      document.getElementById('connectorFormTitle').textContent = `Edit SMPP Connector: ${cid}`;
      document.getElementById('cCid').value = c.cid;
      document.getElementById('cCid').readOnly = true;
      document.getElementById('cProvider').value = c.provider_name || '';
      document.getElementById('cHost').value = c.host || '';
      document.getElementById('cPort').value = c.port || 2775;
      document.getElementById('cUser').value = c.username || '';
      const pwdEl = document.getElementById('cPass');
      pwdEl.value = '';
      pwdEl.required = false;
      pwdEl.placeholder = 'Leave blank to keep existing';
      document.getElementById('pwdReqMark').textContent = '(optional)';
      document.getElementById('cSystype').value = c.systype || '';
      document.getElementById('cSender').value = c.default_sender_id || '';
      const modeMap = { transceiver: 'TRX', transmitter: 'TX', receiver: 'RX' };
      document.getElementById('cBind').value = modeMap[(c.bind_mode || '').toLowerCase()] || 'TRX';
      document.getElementById('cThroughput').value = c.submit_throughput || 10;
      document.getElementById('cTimeout').value = c.bind_timeout || 30;
      document.getElementById('saveConnectorBtn').textContent = 'Update Connector';
      document.getElementById('cancelEditBtn').style.display = 'inline-block';
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function cancelEdit() {
      editingCid = null;
      document.getElementById('connectorForm').reset();
      document.getElementById('connectorFormTitle').textContent = 'Configure Third-Party SMPP Connector (smppccm)';
      document.getElementById('cCid').readOnly = false;
      const pwdEl = document.getElementById('cPass');
      pwdEl.required = true;
      pwdEl.placeholder = '';
      document.getElementById('pwdReqMark').textContent = '*';
      document.getElementById('saveConnectorBtn').textContent = 'Save Connector';
      document.getElementById('cancelEditBtn').style.display = 'none';
    }

    async function saveConnector(e) {
      e.preventDefault();
      const btn = document.getElementById('saveConnectorBtn');
      const fd = new FormData(e.target);
      const body = Object.fromEntries(fd.entries());
      const isEdit = Boolean(editingCid);
      const url = isEdit ? `/api/connectors/${editingCid}` : '/api/connectors';
      const method = isEdit ? 'PUT' : 'POST';
      await withButtonLoading(btn, isEdit ? 'Updating...' : 'Saving...', async () => {
        try {
          await api(url, { method, body: JSON.stringify(body) });
          const savedCid = isEdit ? editingCid : body.cid;
          cancelEdit();
          await refreshAll();
          showAlert(`Connector "${savedCid}" ${isEdit ? 'updated' : 'saved'} successfully.`, 'ok');
        } catch (err) {
          showAlert(err.message, 'err');
        }
      });
    }

    async function connectorAction(cid, action, btn) {
      const label = action === 'delete' ? 'Removing...' : (action === 'bind' ? 'Testing...' : 'Working...');
      await withButtonLoading(btn, label, async () => {
        try {
          if (action === 'delete') {
            await api(`/api/connectors/${cid}`, { method: 'DELETE' });
            showAlert(`Connector "${cid}" removed.`, 'ok');
          } else if (action === 'bind') {
            const res = await api('/api/test/bind', { method: 'POST', body: JSON.stringify({ cid }) });
            document.getElementById('testOutput').textContent = JSON.stringify(res, null, 2);
            switchTab('test');
            showAlert(
              res.bind_success ? `Connector "${cid}" bound (${res.bind_status}).` : `Bind failed for "${cid}": ${res.error || res.bind_status}`,
              res.bind_success ? 'ok' : 'err'
            );
          } else {
            await api(`/api/connectors/${cid}/${action}`, { method: 'POST', body: '{}' });
            showAlert(`Connector "${cid}" ${action}ed.`, 'ok');
          }
          await refreshAll();
        } catch (err) {
          showAlert(err.message, 'err');
        }
      });
    }

    async function loadConnectors() {
      const data = await api('/api/connectors');
      connectorsLoaded = true;
      connectorsCache = {};
      document.getElementById('connectorsCount').textContent = data.connectors.length;
      const tbody = document.getElementById('connectorsBody');
      const smsCid = document.getElementById('smsCid');
      const logCid = document.getElementById('logCid');
      const pduCid = document.getElementById('pduCid');
      const prevSms = smsCid.value;
      const prevLog = logCid.value;
      const prevPdu = pduCid.value;

      tbody.innerHTML = '';
      smsCid.innerHTML = '';
      logCid.innerHTML = '<option value="">All Logs</option>';
      pduCid.innerHTML = '<option value="">All Connectors</option>';

      if (!data.connectors.length) {
        tbody.innerHTML = '<tr><td colspan="9" style="color: var(--muted);">No connectors configured yet.</td></tr>';
      }

      for (const c of data.connectors) {
        connectorsCache[c.cid] = c;
        const bound = (c.session || '').startsWith('BOUND_');
        const badge = bound ? 'badge-ok' : (c.service === 'started' ? 'badge-warn' : 'badge-err');
        tbody.innerHTML += `
          <tr>
            <td><strong>${c.cid}</strong></td>
            <td>${c.provider_name}</td>
            <td>${c.host}:${c.port}</td>
            <td>${c.username}</td>
            <td>${escapeHtml(c.default_sender_id || '-')}</td>
            <td>${c.bind_mode}</td>
            <td>${c.service}</td>
            <td><span class="badge ${badge}">${c.session}</span></td>
            <td>
              <div class="row-actions">
                <button class="ok" onclick="connectorAction('${c.cid}', 'bind', this)">Test Bind</button>
                <button class="secondary" onclick="editConnector('${c.cid}')">Edit</button>
                <button class="secondary" onclick="connectorAction('${c.cid}', 'start', this)">Start</button>
                <button class="secondary" onclick="connectorAction('${c.cid}', 'stop', this)">Stop</button>
                <button class="danger" onclick="connectorAction('${c.cid}', 'delete', this)">Remove</button>
              </div>
            </td>
          </tr>`;
        smsCid.innerHTML += `<option value="${c.cid}">${c.cid} (${c.provider_name} - ${c.session})</option>`;
        logCid.innerHTML += `<option value="${c.cid}">${escapeHtml(c.cid)} (${escapeHtml(c.provider_name)})</option>`;
        pduCid.innerHTML += `<option value="${c.cid}">${escapeHtml(c.cid)} (${escapeHtml(c.provider_name)})</option>`;
      }
      if (prevSms) smsCid.value = prevSms;
      if (prevLog) logCid.value = prevLog;
      if (prevPdu) pduCid.value = prevPdu;
      syncDefaultSender();
    }

    function syncDefaultSender() {
      const cid = document.getElementById('smsCid').value;
      const c = connectorsCache[cid];
      const senderEl = document.getElementById('smsSender');
      senderEl.value = (c && c.default_sender_id) ? c.default_sender_id : '';
    }

    async function runTcpTest(btn) {
      const out = document.getElementById('testOutput');
      await withButtonLoading(btn, 'Testing TCP...', async () => {
        try {
          const res = await api('/api/test/tcp', {
            method: 'POST',
            body: JSON.stringify({
              host: document.getElementById('testHost').value,
              port: Number(document.getElementById('testPort').value),
            }),
          });
          out.textContent = JSON.stringify(res, null, 2);
          showAlert(
            res.tcp_reachable ? `TCP reachable (${res.latency_ms} ms)` : `TCP failed: ${res.error}`,
            res.tcp_reachable ? 'ok' : 'err'
          );
        } catch (err) {
          out.textContent = 'ERROR: ' + err.message;
          showAlert(err.message, 'err');
        }
      });
    }

    async function runDirectBindTest(btn) {
      const out = document.getElementById('testOutput');
      await withButtonLoading(btn, 'Testing Bind...', async () => {
        try {
          const res = await api('/api/test/bind', {
            method: 'POST',
            body: JSON.stringify({
              host: document.getElementById('testHost').value,
              port: Number(document.getElementById('testPort').value),
              username: document.getElementById('testUser').value,
              password: document.getElementById('testPass').value,
              bind_mode: document.getElementById('testBind').value,
            }),
          });
          out.textContent = JSON.stringify(res, null, 2);
          showAlert(
            res.bind_success ? `Direct SMPP Bind succeeded (${res.bind_status})` : `Bind failed: ${res.provider_response || res.error}`,
            res.bind_success ? 'ok' : 'err'
          );
        } catch (err) {
          out.textContent = 'ERROR: ' + err.message;
          showAlert(err.message, 'err');
        }
      });
    }

    async function sendSms(e) {
      e.preventDefault();
      const btn = document.getElementById('sendSmsBtn');
      const out = document.getElementById('smsOutput');
      await withButtonLoading(btn, 'Sending...', async () => {
        try {
          const res = await api('/api/sms/send', {
            method: 'POST',
            body: JSON.stringify({
              cid: document.getElementById('smsCid').value,
              sender_id: document.getElementById('smsSender').value,
              recipient: document.getElementById('smsTo').value,
              content: document.getElementById('smsContent').value,
              schedule_delivery_time: document.getElementById('smsSdt').value.trim() || null,
              validity_period: document.getElementById('smsValidityPeriod').value ? parseInt(document.getElementById('smsValidityPeriod').value, 10) : null,
            }),
          });
          out.textContent = JSON.stringify(res, null, 2);
          await loadSmsHistory();
          showAlert(
            res.submit_status === 'SUBMITTED' ? `SMS submitted (ID: ${res.message_id})` : `SMS submit failed: ${res.submit_response}`,
            res.submit_status === 'SUBMITTED' ? 'ok' : 'err'
          );
        } catch (err) {
          out.textContent = 'ERROR: ' + err.message;
          showAlert(err.message, 'err');
        }
      });
    }

    (function initSdtPicker() {
      const wrap = document.getElementById('sdtWrap');
      const input = document.getElementById('smsSdt');
      const popup = document.getElementById('sdtPopup');
      const monthLabel = document.getElementById('sdtMonthLabel');
      const daysGrid = document.getElementById('sdtDays');
      const hourVal = document.getElementById('sdtHourVal');
      const minVal = document.getElementById('sdtMinVal');
      const ampmVal = document.getElementById('sdtAmPmVal');
      if (!wrap || !input || !popup) return;

      const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
      const now = new Date();
      let viewYear = now.getFullYear();
      let viewMonth = now.getMonth();
      let selDate = new Date(now.getFullYear(), now.getMonth(), now.getDate());
      let hr24 = now.getHours();
      let hour12 = hr24 % 12 || 12;
      let minute = now.getMinutes();
      let ampm = hr24 >= 12 ? 'PM' : 'AM';

      function syncInput() {
        const y = selDate.getFullYear();
        const m = String(selDate.getMonth() + 1).padStart(2, '0');
        const d = String(selDate.getDate()).padStart(2, '0');
        const hh = String(hour12).padStart(2, '0');
        const mm = String(minute).padStart(2, '0');
        input.value = `${y}-${m}-${d} ${hh}:${mm} ${ampm}`;
      }

      function render() {
        monthLabel.textContent = `${months[viewMonth]} ${viewYear}`;
        hourVal.textContent = String(hour12).padStart(2, '0');
        minVal.textContent = String(minute).padStart(2, '0');
        ampmVal.textContent = ampm;

        daysGrid.innerHTML = '';
        const firstDay = new Date(viewYear, viewMonth, 1).getDay();
        const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
        const prevMonthDays = new Date(viewYear, viewMonth, 0).getDate();

        for (let i = firstDay - 1; i >= 0; i--) {
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'sdt-day muted';
          btn.textContent = prevMonthDays - i;
          btn.onclick = () => {
            selDate = new Date(viewYear, viewMonth - 1, prevMonthDays - i);
            viewYear = selDate.getFullYear();
            viewMonth = selDate.getMonth();
            syncInput();
            render();
          };
          daysGrid.appendChild(btn);
        }

        for (let d = 1; d <= daysInMonth; d++) {
          const btn = document.createElement('button');
          btn.type = 'button';
          const isSel = selDate.getFullYear() === viewYear && selDate.getMonth() === viewMonth && selDate.getDate() === d;
          btn.className = 'sdt-day' + (isSel ? ' selected' : '');
          btn.textContent = d;
          btn.onclick = () => {
            selDate = new Date(viewYear, viewMonth, d);
            syncInput();
            render();
          };
          daysGrid.appendChild(btn);
        }

        const totalCells = firstDay + daysInMonth;
        const trailing = (7 - (totalCells % 7)) % 7;
        for (let d = 1; d <= trailing; d++) {
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'sdt-day muted';
          btn.textContent = d;
          btn.onclick = () => {
            selDate = new Date(viewYear, viewMonth + 1, d);
            viewYear = selDate.getFullYear();
            viewMonth = selDate.getMonth();
            syncInput();
            render();
          };
          daysGrid.appendChild(btn);
        }
      }

      input.addEventListener('click', () => {
        const opening = !popup.classList.contains('open');
        popup.classList.toggle('open', opening);
        if (opening) {
          if (!input.value) syncInput();
          render();
        }
      });

      document.getElementById('sdtPrevMonth').onclick = () => {
        viewMonth--;
        if (viewMonth < 0) { viewMonth = 11; viewYear--; }
        render();
      };
      document.getElementById('sdtNextMonth').onclick = () => {
        viewMonth++;
        if (viewMonth > 11) { viewMonth = 0; viewYear++; }
        render();
      };

      popup.querySelectorAll('[data-sdt-adj]').forEach(btn => {
        btn.onclick = () => {
          const [part, deltaStr] = btn.dataset.sdtAdj.split(':');
          const delta = parseInt(deltaStr, 10);
          if (part === 'hour') {
            hour12 = ((hour12 - 1 + delta + 12) % 12) + 1;
          } else if (part === 'min') {
            minute = (minute + delta + 60) % 60;
          } else if (part === 'ampm') {
            ampm = ampm === 'AM' ? 'PM' : 'AM';
          }
          syncInput();
          render();
        };
      });

      document.getElementById('sdtClearBtn').onclick = () => {
        input.value = '';
        popup.classList.remove('open');
      };
      document.getElementById('sdtDoneBtn').onclick = () => {
        if (!input.value) syncInput();
        popup.classList.remove('open');
      };
      document.addEventListener('click', (ev) => {
        if (!wrap.contains(ev.target)) popup.classList.remove('open');
      });
    })();

    function escapeHtml(str) {
      return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    function renderPagination(containerId, pg, onPageFn, onPerPageFn) {
      const el = document.getElementById(containerId);
      if (!pg || pg.total === 0) {
        el.innerHTML = '';
        return;
      }
      el.innerHTML = `
        <div class="row-actions">
          <button type="button" class="secondary" ${pg.page <= 1 ? 'disabled' : ''} onclick="${onPageFn}(${pg.page - 1})">&laquo; Prev</button>
          <span style="font-size: 0.85rem; color: var(--muted);">Page <strong>${pg.page}</strong> of <strong>${pg.last_page}</strong> (${pg.total} total)</span>
          <button type="button" class="secondary" ${pg.page >= pg.last_page ? 'disabled' : ''} onclick="${onPageFn}(${pg.page + 1})">Next &raquo;</button>
        </div>
        <div class="row-actions">
          <label style="margin: 0;">Per page:</label>
          <select style="width: auto;" onchange="${onPerPageFn}(Number(this.value))">
            <option value="15" ${pg.per_page === 15 ? 'selected' : ''}>15</option>
            <option value="25" ${pg.per_page === 25 ? 'selected' : ''}>25</option>
            <option value="50" ${pg.per_page === 50 ? 'selected' : ''}>50</option>
          </select>
        </div>`;
    }

    function changeSmsPerPage(val) {
      smsPerPage = val;
      loadSmsHistory(1);
    }

    function initDefaultMonthDates() {
      const now = new Date();
      const y = now.getFullYear();
      const m = String(now.getMonth() + 1).padStart(2, '0');
      const lastDay = String(new Date(y, now.getMonth() + 1, 0).getDate()).padStart(2, '0');
      const firstDate = `${y}-${m}-01`;
      const lastDate = `${y}-${m}-${lastDay}`;
      ['smsDateFrom', 'pduFrom'].forEach(id => { document.getElementById(id).value = firstDate; });
      ['smsDateTo', 'pduTo'].forEach(id => { document.getElementById(id).value = lastDate; });
    }
    initDefaultMonthDates();

    async function loadSmsHistory(page = smsPage, btn = null) {
      smsPage = page;
      await withButtonLoading(btn, 'Filtering...', async () => {
        const from = document.getElementById('smsDateFrom').value;
        const to = document.getElementById('smsDateTo').value;
        const data = await api(`/api/sms/history?page=${smsPage}&per_page=${smsPerPage}&from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`);
        const total = data.pagination ? data.pagination.total : data.messages.length;
        document.getElementById('smsCount').textContent = total;
        const tbody = document.getElementById('smsHistoryBody');
        tbody.innerHTML = '';
        if (!data.messages.length) {
          tbody.innerHTML = '<tr><td colspan="12" style="color: var(--muted);">No test SMS found in selected date range.</td></tr>';
        }
        for (const m of data.messages) {
          const dlr = m.delivery_status || 'PENDING';
          const dlrBadge = dlr === 'DELIVRD' ? 'badge-ok' : (dlr === 'PENDING' ? 'badge-warn' : 'badge-err');
          const smscAddr = m.smsc_host ? `${m.smsc_host}:${m.smsc_port}` : '-';
          tbody.innerHTML += `
            <tr>
              <td>${escapeHtml(m.message_id || '-')}</td>
              <td>${escapeHtml(m.cid)}</td>
              <td>${escapeHtml(smscAddr)}</td>
              <td>${escapeHtml(m.sender_id)}</td>
              <td>${escapeHtml(m.recipient)}</td>
              <td style="max-width: 220px; white-space: normal; word-break: break-word;">${escapeHtml(m.content || '-')}</td>
              <td><span class="badge ${m.submit_status === 'SUBMITTED' ? 'badge-ok' : 'badge-err'}">${escapeHtml(m.submit_status)}</span></td>
              <td><span class="badge ${dlrBadge}">${escapeHtml(dlr)}</span></td>
              <td>${escapeHtml(m.error_code || '-')}</td>
              <td>${escapeHtml(m.submitted_at || '-')}</td>
              <td>${escapeHtml(m.delivered_at || '-')}</td>
              <td><button type="button" class="secondary" onclick="viewSmsPayloads(${m.id}, this)">Payloads</button></td>
            </tr>`;
        }
        renderPagination('smsPagination', data.pagination, 'loadSmsHistory', 'changeSmsPerPage');
      });
    }

    let modalPduItems = [];

    function copyModalItem(idx) {
      const item = modalPduItems[idx];
      if (!item) return;
      copyText(JSON.stringify(item, null, 2), `Copied ${item.command} JSON!`);
    }

    async function viewSmsPayloads(smsId, btn) {
      await withButtonLoading(btn, 'Loading...', async () => {
        try {
          const data = await api(`/api/sms/${smsId}/payloads`);
          const s = data.sms;
          modalPduItems = data.pdus || [];
          document.getElementById('pduModalTitle').textContent = `SMS #${s.id} (${s.cid} -> ${s.recipient}) — ${modalPduItems.length} SMPP PDU(s)`;
          document.getElementById('pduModalBody').textContent = JSON.stringify(data, null, 2);

          const dlr = s.delivery_status || 'PENDING';
          const dlrBadge = dlr === 'DELIVRD' ? 'badge-ok' : (dlr === 'PENDING' ? 'badge-warn' : 'badge-err');
          let html = `
            <div style="background: var(--panel-alt); border: 1px solid var(--border); border-radius: 6px; padding: 0.65rem 0.85rem; font-size: 0.84rem; display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center;">
              <span><strong>Message ID:</strong> <code>${escapeHtml(s.message_id || '-')}</code></span>
              <span><strong>Sender:</strong> ${escapeHtml(s.sender_id)}</span>
              <span><strong>Recipient:</strong> ${escapeHtml(s.recipient)}</span>
              <span><strong>DLR:</strong> <span class="badge ${dlrBadge}">${escapeHtml(dlr)}</span></span>
              <span><strong>Text:</strong> ${escapeHtml(s.content || '-')}</span>
            </div>`;

          if (!modalPduItems.length) {
            html += '<div style="color: var(--muted); padding: 0.5rem;">No matching SMPP PDUs found for this SMS.</div>';
          }

          modalPduItems.forEach((p, idx) => {
            const dirBadge = p.direction === 'OUTGOING' ? 'badge-warn' : 'badge-ok';
            const stBadge = p.command_status === 'ESME_ROK' ? 'badge-ok' : 'badge-err';
            html += `
              <div style="background: var(--panel-alt); border: 1px solid var(--border); border-radius: 6px; padding: 0.7rem 0.85rem;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 0.5rem;">
                  <div class="row-actions">
                    <span class="badge ${dirBadge}">${escapeHtml(p.direction)}</span>
                    <strong><code>${escapeHtml(p.command)}</code></strong>
                    <span style="font-size: 0.8rem; color: var(--muted);">Seq: ${escapeHtml(p.sequence_number || '-')}</span>
                    <span class="badge ${stBadge}">${escapeHtml(p.command_status || '-')}</span>
                    <span style="font-size: 0.8rem; color: var(--muted);">${escapeHtml(p.event_time_ist || '-')}</span>
                  </div>
                  <button type="button" class="secondary" onclick="copyModalItem(${idx})">Copy</button>
                </div>
                <pre style="margin: 0; max-height: 220px;">${escapeHtml(JSON.stringify(p.payload, null, 2))}</pre>
              </div>`;
          });

          document.getElementById('pduModalCards').innerHTML = html;
          document.getElementById('pduModal').classList.add('show');
        } catch (err) {
          showAlert('Failed to load related payloads: ' + err.message, 'err');
        }
      });
    }

    async function loadLogs(btn) {
      await withButtonLoading(btn, 'Loading...', async () => {
        const cid = document.getElementById('logCid').value;
        lastLogs = await api(`/api/logs?cid=${encodeURIComponent(cid)}&lines=120`);
        renderLogs();
        if (btn) showAlert('Logs reloaded.', 'ok');
      });
    }

    function renderLogs() {
      const cat = document.getElementById('logCat').value;
      const lines = cat === 'all' ? lastLogs.lines : (lastLogs.categorized[cat] || []);
      document.getElementById('logsOutput').textContent = lines.length ? lines.join('\n') : 'No matching log entries.';
    }

    let pduCache = {};

    function showPduModal(id) {
      const p = pduCache[id];
      if (!p) return;
      document.getElementById('pduModalTitle').textContent = `${p.cid} — ${p.command} (${p.direction}, Seq ${p.sequence_number || '-'})`;
      const fullObj = {
        event_time_ist: p.event_time,
        cid: p.cid,
        direction: p.direction,
        command: p.command,
        sequence_number: p.sequence_number,
        command_status: p.command_status,
        raw_hex: p.raw_hex || '',
        payload: p.payload_json,
      };
      const jsonStr = JSON.stringify(fullObj, null, 2);
      document.getElementById('pduModalBody').textContent = jsonStr;
      document.getElementById('pduModalCards').innerHTML = `<pre style="margin: 0; max-height: 64vh;">${escapeHtml(jsonStr)}</pre>`;
      document.getElementById('pduModal').classList.add('show');
    }

    function closePduModal() {
      document.getElementById('pduModal').classList.remove('show');
    }

    async function copyText(text, label = 'Copied to clipboard.') {
      try {
        await navigator.clipboard.writeText(text);
        showAlert(label, 'ok');
      } catch {
        const ta = document.createElement('textarea');
        ta.value = text;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        ta.remove();
        showAlert(label, 'ok');
      }
    }

    function copyPduRow(id) {
      const p = pduCache[id];
      if (!p) return;
      copyText(JSON.stringify(p.payload_json, null, 2), `Copied ${p.command} JSON!`);
    }

    function copyModalPdu() {
      const text = document.getElementById('pduModalBody').textContent;
      copyText(text, 'Copied full PDU JSON!');
    }

    function goPduPage(page) {
      loadPduLogs(null, page);
    }

    function changePduPerPage(val) {
      pduPerPage = val;
      loadPduLogs(null, 1);
    }

    async function loadPduLogs(btn = null, page = pduPage) {
      pduPage = page;
      await withButtonLoading(btn, 'Loading...', async () => {
        try {
          const cid = document.getElementById('pduCid').value;
          const cmd = document.getElementById('pduCmd').value;
          const from = document.getElementById('pduFrom').value;
          const to = document.getElementById('pduTo').value;
          const data = await api(`/api/pdu-logs?cid=${encodeURIComponent(cid)}&command=${encodeURIComponent(cmd)}&from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}&page=${pduPage}&per_page=${pduPerPage}`);
          const total = data.pagination ? data.pagination.total : data.pdus.length;
          document.getElementById('pduCount').textContent = total;
          pduCache = {};
          const tbody = document.getElementById('pduLogsBody');
          tbody.innerHTML = '';
          if (!data.pdus.length) {
            tbody.innerHTML = '<tr><td colspan="8" style="color: var(--muted);">No SMPP PDU payloads recorded yet.</td></tr>';
          }
          for (const p of data.pdus) {
            pduCache[p.id] = p;
            const dirBadge = p.direction === 'OUTGOING' ? 'badge-warn' : 'badge-ok';
            const stBadge = p.command_status === 'ESME_ROK' ? 'badge-ok' : 'badge-err';
            const jsonPretty = JSON.stringify(p.payload_json, null, 2);
            tbody.innerHTML += `
              <tr>
                <td>${escapeHtml(p.event_time || '-')}</td>
                <td><strong>${escapeHtml(p.cid)}</strong></td>
                <td><span class="badge ${dirBadge}">${escapeHtml(p.direction)}</span></td>
                <td><code>${escapeHtml(p.command)}</code></td>
                <td>${escapeHtml(p.sequence_number || '-')}</td>
                <td><span class="badge ${stBadge}">${escapeHtml(p.command_status || '-')}</span></td>
                <td><textarea readonly class="pdu-box">${escapeHtml(jsonPretty)}</textarea></td>
                <td>
                  <div class="row-actions">
                    <button class="secondary" onclick="showPduModal(${p.id})">Show Log</button>
                    <button onclick="copyPduRow(${p.id})">Copy</button>
                  </div>
                </td>
              </tr>`;
          }
          renderPagination('pduPagination', data.pagination, 'goPduPage', 'changePduPerPage');
          if (btn) showAlert('SMPP payloads reloaded.', 'ok');
        } catch (err) {
          showAlert('Failed to load payloads: ' + err.message, 'err');
        }
      });
    }

    async function refreshAll(btn) {
      const targetBtn = btn || document.getElementById('refreshAllBtn');
      await withButtonLoading(targetBtn, 'Loading...', async () => {
        try {
          await loadTabData(activeTab);
          if (btn) showAlert(`Refreshed "${activeTab}" tab.`, 'ok');
        } catch (err) {
          showAlert('Refresh failed: ' + err.message, 'err');
        }
      });
    }

    const initialTab = location.hash.replace('#', '');
    if (['connectors', 'test', 'sms', 'logs', 'pdus', 'docs'].includes(initialTab)) {
      switchTab(initialTab);
    } else {
      switchTab('connectors');
    }
  </script>
</body>

</html>