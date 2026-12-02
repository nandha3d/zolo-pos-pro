<div class="row align-items-start" data-purchase-item>
    <div class="col-md">
        <x-ui.field :for="'ingredient_' . $index" label="Ingredient" required>
            <x-ui.select :id="'ingredient_' . $index" :name="'items[' . $index . '][ingredient_id]'"
                :options="['' => 'Select ingredient'] + $ingredients" :selected="$item['ingredient_id'] ?? null" required />
        </x-ui.field>
    </div>
    <div class="col-md">
        <x-ui.field :for="'quantity_' . $index" label="Quantity" required>
            <x-ui.input :id="'quantity_' . $index" :name="'items[' . $index . '][quantity_amount]'"
                :value="$item['quantity_amount'] ?? ''" inputmode="decimal" required />
        </x-ui.field>
    </div>
    <div class="col-md">
        <x-ui.field :for="'price_' . $index" label="Unit price" required>
            <x-ui.input :id="'price_' . $index" :name="'items[' . $index . '][unit_price]'"
                :value="$item['unit_price'] ?? ''" inputmode="decimal" required />
        </x-ui.field>
    </div>
    <div class="col-md-auto mb-3" data-purchase-remove>
        <x-ui.danger-button mode="ghost" type="button" size="sm" icon="trash" label="Remove ingredient" />
    </div>
</div>
