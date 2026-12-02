@props([
    'siteName' => 'Zolo POS Pro',
    'loginAction' => '/login',
    'pinLoginAction' => '/login/pin',
    'forgotPasswordUrl' => '/forgot-password',
])
<x-layout.auth-shell :title="$siteName . ' — Login'">
    <x-ui.card>
        <div class="text-center mb-4">
            <x-ui.badge variant="info" dataTest="brand-badge">ZP</x-ui.badge>
            <h4 class="fw-bold mt-2 mb-0">{{ $siteName }}</h4>
        </div>

        @if ($errors->any())
            <x-ui.alert variant="danger" dataTest="login-error">
                {{ $errors->first() }}
            </x-ui.alert>
        @endif

        @if (session('status'))
            <x-ui.alert variant="success">
                {{ session('status') }}
            </x-ui.alert>
        @endif

        <ul class="nav nav-pills nav-fill mb-3" role="tablist">
            <li class="nav-item" role="presentation">
                <x-ui.button variant="outline" size="sm" label="Username / Email" data-bs-toggle="tab" data-bs-target="#tab-credentials" class="w-100" />
            </li>
            <li class="nav-item" role="presentation">
                <x-ui.button variant="ghost" size="sm" label="PIN Login" data-bs-toggle="tab" data-bs-target="#tab-pin" class="w-100" />
            </li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="tab-credentials" role="tabpanel">
                <form method="POST" action="{{ $loginAction }}">
                    @csrf
                    <x-ui.field for="email_address" label="Email or Username" :required="true">
                        <x-ui.input name="email_address" type="text" :value="old('email_address')" autocomplete="username" :required="true" />
                    </x-ui.field>
                    <x-ui.field for="password" label="Password" :required="true">
                        <x-ui.input name="password" type="password" autocomplete="current-password" :required="true" />
                    </x-ui.field>
                    <x-ui.action-button tone="primary" type="submit" size="md" icon="lock" label="Login to Continue" dataTest="login-submit" class="w-100" />
                </form>
            </div>

            <div class="tab-pane fade" id="tab-pin" role="tabpanel">
                <form method="POST" action="{{ $pinLoginAction }}">
                    @csrf
                    <x-ui.field for="login_pin" label="Cashier / Waiter PIN" :required="true">
                        <x-ui.input name="login_pin" type="password" maxlength="12" inputmode="numeric" :required="true" />
                    </x-ui.field>
                    <x-ui.action-button tone="primary" type="submit" size="md" icon="key" label="Sign In with PIN" dataTest="pin-login-submit" class="w-100" />
                </form>
            </div>
        </div>

        <div class="text-center mt-3">
            <a href="{{ $forgotPasswordUrl }}" class="small text-decoration-none">Forgot Password?</a>
        </div>
    </x-ui.card>
</x-layout.auth-shell>
