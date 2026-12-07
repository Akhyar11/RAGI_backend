<?php

namespace App\Http\Requests\Sippm;

class StoreMasterKategoriLuaranRequest extends BaseMasterReferensiRequest
{
    protected function tableName(): string
    {
        return 'sippm_master_kategori_luaran';
    }

    protected function isUpdate(): bool
    {
        return false;
    }
}
