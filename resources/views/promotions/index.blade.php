@props(['promotions' => collect(), 'menuOptions' => [], 'canAdd' => false])
<x-layout.app-shell title="Zolo-POS-Pro" header="Promotions">
    <x-patterns.page-header title="Promotions & Discounts" subtitle="Scheduled menu offers & discount rules" />

    <div class="row g-3">
        @if ($canAdd)
            <div class="col-12 col-lg-4">
                <x-ui.card title="Create Promotion">
                    <form method="POST" action="{{ route('promotions.store') }}">
                        @csrf
                        <x-ui.field for="title" label="Promotion Title" :required="true">
                            <x-ui.input id="title" name="title" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="type" label="Offer Type" :required="true">
                            <x-ui.select id="type" name="type" :options="[1 => 'Discount (%)', 2 => 'Free Item']" selected="1" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="food_menu_id" label="Target Menu Item">
                            <x-ui.select id="food_menu_id" name="food_menu_id" :options="$menuOptions" />
                        </x-ui.field>
                        <x-ui.field for="discount" label="Discount Value / %">
                            <x-ui.input id="discount" name="discount" value="10%" />
                        </x-ui.field>
                        <x-ui.field for="start_date" label="Start Date" :required="true">
                            <x-ui.input id="start_date" name="start_date" type="date" :required="true" />
                        </x-ui.field>
                        <x-ui.field for="end_date" label="End Date" :required="true">
                            <x-ui.input id="end_date" name="end_date" type="date" :required="true" />
                        </x-ui.field>
                        <x-ui.action-button tone="primary" type="submit" size="sm" icon="tag" label="Save Promotion" />
                    </form>
                </x-ui.card>
            </div>
        @endif

        <div class="col-12 {{ $canAdd ? 'col-lg-8' : '' }}">
            <x-ui.card title="Active & Scheduled Promotions">
                <x-patterns.data-grid :columns="['Title', 'Type', 'Discount', 'Start Date', 'End Date', 'Status']" emptyText="No promotions configured.">
                    @foreach ($promotions as $promo)
                        <tr>
                            <td class="fw-semibold">{{ $promo->title }}</td>
                            <td>{{ (int) $promo->type === 1 ? 'Discount' : 'Free Item' }}</td>
                            <td>{{ $promo->discount }}</td>
                            <td>{{ $promo->start_date }}</td>
                            <td>{{ $promo->end_date }}</td>
                            <td><x-ui.badge :variant="(int) $promo->status === 1 ? 'success' : 'warning'">{{ (int) $promo->status === 1 ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </x-patterns.data-grid>
            </x-ui.card>
        </div>
    </div>
</x-layout.app-shell>
