<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Start Your Zolo POS Pro Workspace</title>
    @vite(['resources/css/app.css', 'resources/js/saas-ui.ts'])
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100 p-3">
    <main class="card shadow-sm w-100" style="max-width: 540px;">
        <div class="card-body p-4">
            <h1 class="h4 fw-bold mb-1">Create Merchant Workspace</h1>
            <p class="small text-muted mb-4">Your account starts in <code>pending_verification</code> until email ownership is confirmed.</p>

            <div id="signup-feedback" class="alert d-none" role="alert"></div>

            <form id="merchant-signup-form" class="vstack gap-3">
                <div>
                    <label for="business_name" class="form-label">Business Name</label>
                    <input id="business_name" name="business_name" type="text" class="form-control" required maxlength="50">
                </div>
                <div class="row g-2">
                    <div class="col-md-6">
                        <label for="full_name" class="form-label">Owner Name</label>
                        <input id="full_name" name="full_name" type="text" class="form-control" required maxlength="60">
                    </div>
                    <div class="col-md-6">
                        <label for="phone" class="form-label">Phone</label>
                        <input id="phone" name="phone" type="text" class="form-control" required maxlength="50">
                    </div>
                </div>
                <div>
                    <label for="email_address" class="form-label">Owner Email</label>
                    <input id="email_address" name="email_address" type="email" class="form-control" required maxlength="191">
                </div>
                <div>
                    <label for="password" class="form-label">Password (min 8 chars)</label>
                    <input id="password" name="password" type="password" class="form-control" required minlength="8">
                </div>
                <div>
                    <label for="saas_plan_id" class="form-label">SaaS Plan</label>
                    <select id="saas_plan_id" name="saas_plan_id" class="form-select">
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}">
                                {{ $plan->name }} — {{ $plan->currency_code }} {{ number_format($plan->price_minor / 100, 2) }}/{{ $plan->billing_interval }} ({{ $plan->trial_days }}d trial)
                            </option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-primary w-100" data-testid="merchant-signup-submit">Create Workspace</button>
            </form>

            <hr class="my-4">

            <h2 class="h6 fw-bold">Verify Onboarding Token</h2>
            <form id="merchant-verify-form" class="d-flex gap-2 mt-2">
                <input id="verify_token" name="token" type="text" class="form-control form-control-sm" placeholder="Paste verification token" required>
                <button type="submit" class="btn btn-outline-success btn-sm text-nowrap" data-testid="merchant-verify-submit">Verify Email</button>
            </form>

            <div class="mt-3 text-center small">
                <a href="{{ route('login') }}">Already verified? Sign in</a>
            </div>
        </div>
    </main>
</body>
</html>
