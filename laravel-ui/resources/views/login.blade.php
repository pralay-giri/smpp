<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Login — SMPP Testing Console</title>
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
      --err: #ef4444;
    }

    [data-theme="light"] {
      --bg: #f1f5f9;
      --panel: #ffffff;
      --panel-alt: #f8fafc;
      --border: #cbd5e1;
      --text: #0f172a;
      --muted: #475569;
      --accent: #0284c7;
      --err: #dc2626;
    }

    * { box-sizing: border-box; }

    body {
      margin: 0;
      min-height: 100vh;
      font-family: system-ui, -apple-system, sans-serif;
      background: var(--bg);
      color: var(--text);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 1.5rem;
    }

    .login-card {
      width: 100%;
      max-width: 400px;
      background: var(--panel);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 1.75rem;
      box-shadow: 0 18px 40px rgba(0, 0, 0, 0.28);
    }

    .brand {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      margin-bottom: 1.25rem;
    }

    .brand img {
      height: 36px;
      width: auto;
      border-radius: 6px;
      object-fit: contain;
    }

    .brand h1 {
      margin: 0;
      font-size: 1.1rem;
      color: var(--accent);
    }

    .brand p {
      margin: 0.15rem 0 0;
      font-size: 0.8rem;
      color: var(--muted);
    }

    .field {
      margin-bottom: 1rem;
    }

    label {
      display: block;
      font-size: 0.8rem;
      color: var(--muted);
      margin-bottom: 0.35rem;
    }

    input[type="text"],
    input[type="email"],
    input[type="password"] {
      width: 100%;
      padding: 0.55rem 0.7rem;
      background: var(--panel-alt);
      color: var(--text);
      border: 1px solid var(--border);
      border-radius: 6px;
      font-size: 0.9rem;
    }

    input:focus {
      outline: none;
      border-color: var(--accent);
    }

    .remember {
      display: flex;
      align-items: center;
      gap: 0.45rem;
      font-size: 0.82rem;
      color: var(--muted);
      margin-bottom: 1.15rem;
      cursor: pointer;
    }

    button {
      width: 100%;
      background: var(--accent);
      color: #0b1120;
      border: none;
      border-radius: 6px;
      padding: 0.65rem 1rem;
      font-size: 0.9rem;
      font-weight: 700;
      cursor: pointer;
    }

    button:hover {
      opacity: 0.92;
    }

    .error-box {
      background: rgba(239, 68, 68, 0.14);
      border: 1px solid var(--err);
      color: var(--err);
      border-radius: 6px;
      padding: 0.6rem 0.75rem;
      font-size: 0.82rem;
      margin-bottom: 1rem;
    }
  </style>
</head>

<body>
  <div class="login-card">
    <div class="brand">
      <img src="/logo-iotivity.jpg" alt="IoTivity" />
      <div>
        <h1>Local SMPP Testing Console</h1>
        <p>Sign in to continue</p>
      </div>
    </div>

    @if ($errors->any())
      <div class="error-box">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ url('/login') }}">
      @csrf
      <div class="field">
        <label for="email">Username / Email</label>
        <input id="email" name="email" type="text" value="{{ old('email') }}" placeholder="smpp@iotivity.in" required autofocus />
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" placeholder="Enter password" required />
      </div>
      <label class="remember">
        <input type="checkbox" name="remember" value="1" />
        <span>Remember me</span>
      </label>
      <button type="submit">Sign In</button>
    </form>
  </div>

  <script>
    const savedTheme = localStorage.getItem('smpp_console_theme') || 'dark';
    document.documentElement.setAttribute('data-theme', savedTheme);
  </script>
</body>

</html>
