<x-layout.auth-shell title="Zolo POS Pro — Forgot Password">
    <x-ui.card title="Reset Password">
        <form method="POST" action="{{ route('legacy.forgot-step-one') }}">
            @csrf
            <x-ui.field for="email_address" label="Registered Email" :required="true">
                <x-ui.input name="email_address" type="email" :required="true" />
            </x-ui.field>
            <x-ui.button type="submit" variant="primary" label="Request Reset" />
        </form>
        <div class="text-center mt-3">
            <a href="{{ route('login') }}" class="small text-decoration-none">Back to Login</a>
        </div>
    </x-ui.card>
</x-layout.auth-shell>
