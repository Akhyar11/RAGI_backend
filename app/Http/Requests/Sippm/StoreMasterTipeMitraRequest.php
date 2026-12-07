<?php

namespace App\Http\Requests\Sippm;

class StoreMasterTipeMitraRequest extends BaseMasterReferensiRequest
{
    protected function tableName(): string
    {
        return 'sippm_master_tipe_mitra';
    }

    protected function isUpdate(): bool
    {
        return false;
    }
}
