@script
    <script>
        $wire.on('focus-field', ({ field }) => {
            setTimeout(() => {
                const element = document.getElementById(field);

                if (! element) {
                    return;
                }

                const input = element.matches('input, textarea, select, button')
                    ? element
                    : (
                        element.querySelector('input:not([type="hidden"]):not([disabled])')
                        || element.querySelector('[role="combobox"], button:not([disabled])')
                        || element.querySelector('textarea, select')
                    );

                if (! input || input.disabled || input.readOnly) {
                    return;
                }

                input.focus();

                if (typeof input.select === 'function' && input.type !== 'date') {
                    input.select();
                }
            }, 150);
        });
    </script>
@endscript
