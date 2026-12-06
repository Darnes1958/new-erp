<?php

namespace App\Models\Concerns;

trait HasMergedContractAmount
{
    public function mergedFromPreviousLabel(): ?string
    {
        if ((float) $this->merged_amount <= 0) {
            return null;
        }

        $amount = number_format((float) $this->merged_amount, 3, '.', ',');

        if ($this->previous_contract_id) {
            return $amount.' من العقد '.$this->previous_contract_id;
        }

        return $amount;
    }
}
