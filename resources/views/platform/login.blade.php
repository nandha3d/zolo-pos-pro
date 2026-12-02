<x-layout.auth-shell title="Zolo Platform Control Plane — Sign In">
    <x-ui.card title="Platform Control Plane">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <span class="small text-muted">Isolated internal operator access.</span>
            <x-ui.badge variant="warning">{{ config('app.env') }}</x-ui.badge>
        </div>

        <div id="platform-auth-alert" class="alert alert-danger d-none" role="alert"></div>

        <form id="platform-login-form" novalidate>
            <x-ui.field for="platform-email" label="Operator Email" :required="true">
                <x-ui.input id="platform-email" name="email" type="email" autocomplete="email" :required="true" />
            </x-ui.field>
            <x-ui.field for="platform-password" label="Password" :required="true">
                <x-ui.input id="platform-password" name="password" type="password" autocomplete="current-password" :required="true" />
            </x-ui.field>
            <x-ui.button type="submit" variant="primary" label="Continue to MFA" dataTest="platform-login-submit" />
        </form>
    </x-ui.card>

    @push('scripts')
        @vite(['resources/js/platform.ts'])
    @endpush
</x-layout.auth-shell>
