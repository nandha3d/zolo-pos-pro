<x-layout.public-shell title="Start Your Zolo POS Pro Workspace">
    <div class="container z-lock-container">
        <x-ui.card title="Create Merchant Workspace">
            <p class="small text-muted mb-3">Your account starts in <code>pending_verification</code> until email ownership is confirmed.</p>

            <div id="signup-feedback" class="alert d-none" role="alert"></div>

            <form id="merchant-signup-form" class="vstack gap-3 mb-4">
                <x-ui.field for="business_name" label="Business Name" :required="true">
                    <x-ui.input name="business_name" maxlength="50" :required="true" />
                </x-ui.field>
                <div class="row g-2">
                    <div class="col-md-6">
                        <x-ui.field for="full_name" label="Owner Name" :required="true">
                            <x-ui.input name="full_name" maxlength="60" :required="true" />
                        </x-ui.field>
                    </div>
                    <div class="col-md-6">
                        <x-ui.field for="phone" label="Phone" :required="true">
                            <x-ui.input name="phone" maxlength="50" :required="true" />
                        </x-ui.field>
                    </div>
                </div>
                <x-ui.field for="email_address" label="Owner Email" :required="true">
                    <x-ui.input name="email_address" type="email" maxlength="191" :required="true" />
                </x-ui.field>
                <x-ui.field for="password" label="Password (min 8 chars)" :required="true">
                    <x-ui.input name="password" type="password" :required="true" />
                </x-ui.field>
                <x-ui.field for="saas_plan_id" label="SaaS Plan">
                    <x-ui.select name="saas_plan_id">
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}">
                                {{ $plan->name }} — {{ $plan->currency_code }} {{ number_format($plan->price_minor / 100, 2) }}/{{ $plan->billing_interval }} ({{ $plan->trial_days }}d trial)
                            </option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.button type="submit" variant="primary" label="Create Workspace" dataTest="merchant-signup-submit" />
            </form>

            <hr class="my-3">
            <h2 class="h6 fw-bold">Verify Onboarding Token</h2>
            <form id="merchant-verify-form" class="d-flex gap-2 mt-2 align-items-end">
                <div class="flex-grow-1">
                    <x-ui.field for="verify_token" label="Verification Token" :required="true">
                        <x-ui.input id="verify_token" name="token" placeholder="Paste verification token" :required="true" />
                    </x-ui.field>
                </div>
                <div class="mb-3">
                    <x-ui.button type="submit" variant="secondary" size="sm" label="Verify Email" dataTest="merchant-verify-submit" />
                </div>
            </form>

            <div class="mt-2 text-center small">
                <a href="{{ route('login') }}">Already verified? Sign in</a>
            </div>
        </x-ui.card>
    </div>

    @push('scripts')
        @vite(['resources/js/saas-ui.ts'])
    @endpush
</x-layout.public-shell>
