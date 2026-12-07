<?php

namespace App\Http\Requests\Sippm;

class UpdateMasterJenisMitraRequest extends BaseMasterReferensiRequest
{
    protected function tableName(): string
    {
        return 'sippm_master_jenis_mitra';
    }

    protected function isUpdate(): bool
    {
        return true;
    }
}
