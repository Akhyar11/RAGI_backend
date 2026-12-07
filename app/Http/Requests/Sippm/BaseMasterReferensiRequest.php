<?php

namespace App\Http\Requests\Sippm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class BaseMasterReferensiRequest extends FormRequest
{
    abstract protected function tableName(): string;

    abstract protected function isUpdate(): bool;

    public function authorize(): bool
    {
        $permission = $this->isUpdate() ? 'sippm.master.update' : 'sippm.master.create';

        return (bool) $this->user()?->can($permission);
    }

    public function rules(): array
    {
        $ignoreId = $this->isUpdate() ? $this->route('id') : null;
        $uniqueKode = Rule::unique($this->tableName(), 'kode');
        if ($ignoreId) {
            $uniqueKode->ignore($ignoreId);
        }

        return [
            'kode' => ['nullable', 'string', 'max:50', $uniqueKode],
            'nama' => [$this->isUpdate() ? 'sometimes' : 'required', 'required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
