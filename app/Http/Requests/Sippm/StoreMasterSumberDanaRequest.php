<?php

namespace App\Http\Requests\Sippm;

class StoreMasterSumberDanaRequest extends BaseMasterReferensiRequest
{
    protected function tableName(): string
    {
        return 'sippm_master_sumber_dana';
    }

    protected function isUpdate(): bool
    {
        return false;
    }
}
