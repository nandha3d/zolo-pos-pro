@props([
    'siteName' => 'Zolo POS Pro',
    'loginAction' => '/login',
    'pinLoginAction' => '/login/pin',
    'forgotPasswordUrl' => '/forgot-password',
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $siteName }} — Login</title>
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
    <div class="container" style="max-width: 440px;">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <div class="text-center mb-4">
                    <span class="badge bg-primary fs-5 mb-2">ZP</span>
                    <h4 class="fw-bold mb-0">{{ $siteName }}</h4>
                </div>

                @if ($errors->any())
                    <div class="alert alert-danger py-2" role="alert" data-testid="login-error">
                        {{ $errors->first() }}
                    </div>
                @endif

                @if (session('status'))
                    <div class="alert alert-success py-2" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                <ul class="nav nav-pills nav-fill mb-3" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-credentials" type="button" role="tab">Username / Email</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-pin" type="button" role="tab">PIN Login</button>
                    </li>
                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade show active" id="tab-credentials" role="tabpanel">
                        <form method="POST" action="{{ $loginAction }}">
                            @csrf
                            <div class="mb-3">
                                <label for="email_address" class="form-label">Email or Username</label>
                                <input id="email_address" type="text" name="email_address" value="{{ old('email_address') }}" class="form-control" required autocomplete="username">
                            </div>
                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input id="password" type="password" name="password" class="form-control" required autocomplete="current-password">
                            </div>
                            <button type="submit" class="btn btn-primary w-100" data-testid="login-submit">Login to Continue</button>
                        </form>
                    </div>

                    <div class="tab-pane fade" id="tab-pin" role="tabpanel">
                        <form method="POST" action="{{ $pinLoginAction }}">
                            @csrf
                            <div class="mb-3">
                                <label for="login_pin" class="form-label">Cashier / Waiter PIN</label>
                                <input id="login_pin" type="password" name="login_pin" class="form-control text-center fs-4" maxlength="12" inputmode="numeric" required>
                            </div>
                            <button type="submit" class="btn btn-primary w-100" data-testid="pin-login-submit">Sign In with PIN</button>
                        </form>
                    </div>
                </div>

                <div class="text-center mt-3">
                    <a href="{{ $forgotPasswordUrl }}" class="small text-decoration-none">Forgot Password?</a>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
