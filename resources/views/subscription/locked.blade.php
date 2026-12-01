@props([
    'businessName' => 'Zolo-POS- Pro',
    'reason' => 'Your subscription has expired or could not be verified.',
    'uploadAction' => '#',
    'refreshAction' => '#',
])
<x-layouts.app :title="$businessName" subscriptionStatus="expired">
    <div class="container py-5" style="max-width: 640px;">
        <div class="card shadow-sm border-danger">
            <div class="card-body p-4">
                <h4 class="card-title text-danger mb-2">
                    <i class="bi bi-shield-lock me-2"></i>Subscription Renewal Required
                </h4>
                <p class="text-muted mb-4">{{ $reason }}</p>

                <div class="d-flex flex-column gap-3">
                    <form method="POST" action="{{ $refreshAction }}">
                        @csrf
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-arrow-clockwise me-1"></i> Refresh Subscription Online
                        </button>
                    </form>

                    <hr class="my-1">

                    <form method="POST" action="{{ $uploadAction }}" enctype="multipart/form-data">
                        @csrf
                        <label for="zolosub_file" class="form-label fw-semibold">Offline / Air-Gapped Renewal (<code>.zolosub</code>)</label>
                        <div class="input-group">
                            <input type="file" class="form-control" id="zolosub_file" name="subscription_file" accept=".zolosub,.json" required>
                            <button type="submit" class="btn btn-outline-dark">Upload Key</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
