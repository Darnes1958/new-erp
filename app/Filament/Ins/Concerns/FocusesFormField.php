<?php

namespace App\Filament\Ins\Concerns;

trait FocusesFormField
{
    public function focusField(string $field): void
    {
        $this->dispatch('focus-field', field: $field);
    }
}
