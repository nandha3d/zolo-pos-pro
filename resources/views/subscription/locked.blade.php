@props([
    'businessName' => 'Zolo-POS- Pro',
    'reason' => 'Your subscription has expired or could not be verified.',
    'uploadAction' => '#',
    'refreshAction' => '#',
])
<x-layout.app-shell :title="$businessName" subscriptionStatus="expired" header="Subscription Renewal">
    <div class="container z-lock-container py-4">
        <x-ui.card title="Subscription Renewal Required" dataTest="subscription-lock-card">
            <x-ui.alert variant="danger">{{ $reason }}</x-ui.alert>

            <form method="POST" action="{{ $refreshAction }}" class="mb-3">
                @csrf
                <x-ui.button type="submit" variant="primary" icon="sync" label="Refresh Subscription Online" />
            </form>

            <form method="POST" action="{{ $uploadAction }}" enctype="multipart/form-data">
                @csrf
                <x-ui.field for="zolosub_file" label="Offline / Air-Gapped Renewal (.zolosub)" :required="true">
                    <x-ui.input name="subscription_file" id="zolosub_file" type="file" accept=".zolosub,.json" :required="true" />
                </x-ui.field>
                <x-ui.button type="submit" variant="secondary" icon="lock" label="Upload Key" />
            </form>
        </x-ui.card>
    </div>
</x-layout.app-shell>
