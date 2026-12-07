<x-filament-panels::page>
    <div id="count-line-keyboard">
        {{ $this->content }}
    </div>

    @script
    <script>
        @include('filament.partials.keyboard-entry', [
            'keyboardEntry' => [
                'rootId' => 'count-line-keyboard',
                'fieldIds' => [
                    'warehouse_id',
                    'item_id',
                    'actual_balance',
                    'store_count_line',
                ],
                'commitWhenFilled' => ['actual_balance'],
                'commitAlways' => [],
                'stayOnOpenSelect' => [],
            ],
        ])

        const openItemSelect = () => {
            const button = document.getElementById('item_id');

            if (! button?.matches('.fi-select-input-btn')) {
                return;
            }

            button.focus();

            if (button.querySelector('.fi-select-input-placeholder')) {
                button.click();
            }
        };

        $wire.on('focus-field', ({ field }) => {
            if (field !== 'item_id') {
                return;
            }

            setTimeout(openItemSelect, 250);
            setTimeout(openItemSelect, 600);
        });
    </script>
    @endscript
</x-filament-panels::page>
