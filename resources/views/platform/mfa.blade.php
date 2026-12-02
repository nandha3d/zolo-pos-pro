<x-layout.auth-shell title="Zolo Platform Control Plane — MFA Verification">
    <x-ui.card title="Two-Factor Verification">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <span class="small text-muted">Enter your 6-digit TOTP or recovery code.</span>
            <x-ui.badge variant="info">MFA Required</x-ui.badge>
        </div>

        <div id="platform-mfa-alert" class="alert alert-danger d-none" role="alert"></div>

        <form id="platform-mfa-form" novalidate>
            <x-ui.field for="platform-mfa-code" label="Authenticator or Recovery Code" :required="true">
                <x-ui.input id="platform-mfa-code" name="code" autocomplete="one-time-code" placeholder="123456" :required="true" />
            </x-ui.field>
            <x-ui.button type="submit" variant="primary" label="Verify MFA" dataTest="platform-mfa-submit" />
        </form>
    </x-ui.card>

    @push('scripts')
        @vite(['resources/js/platform.ts'])
    @endpush
</x-layout.auth-shell>
