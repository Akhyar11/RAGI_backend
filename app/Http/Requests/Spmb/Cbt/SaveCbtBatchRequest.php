<?php

namespace App\Http\Requests\Spmb\Cbt;

use App\Models\Spmb\CbtSoal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveCbtBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('spmb.cbt.manage');
    }

    public function rules(): array
    {
        return [
            'judul' => ['required', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
            'soal' => ['required', 'array', 'min:1', 'max:200'],
            'soal.*.id' => ['nullable', 'integer', 'distinct'],
            'soal.*.kategori_id' => ['nullable', 'integer', Rule::exists('spmb_cbt_kategori', 'id')->whereNull('deleted_at')],
            'soal.*.tipe_soal' => ['required', 'string', Rule::in(CbtSoal::TIPE)],
            'soal.*.tingkat_kesulitan' => ['nullable', 'string', Rule::in(CbtSoal::TINGKAT)],
            'soal.*.bobot' => ['required', 'numeric', 'min:0', 'max:100'],
            'soal.*.pertanyaan' => ['required', 'string'],
            'soal.*.gambar_path' => CbtSoal::GAMBAR_PATH_RULES,
            'soal.*.kunci_jawaban' => ['nullable', 'string'],
            'soal.*.pembahasan' => ['nullable', 'string'],
            'soal.*.opsi' => ['nullable', 'array', 'max:10'],
            'soal.*.opsi.*.teks' => ['nullable', 'string', 'required_without:soal.*.opsi.*.gambar_path'],
            'soal.*.opsi.*.gambar_path' => CbtSoal::GAMBAR_PATH_RULES,
            'soal.*.opsi.*.is_benar' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ((array) $this->input('soal', []) as $index => $soal) {
                if (($soal['tipe_soal'] ?? null) !== CbtSoal::TIPE_PILIHAN_GANDA) {
                    continue;
                }
                $opsi = collect($soal['opsi'] ?? []);
                if ($opsi->count() < 2 || $opsi->filter(fn ($o) => ! empty($o['is_benar']))->count() !== 1) {
                    $validator->errors()->add(
                        "soal.{$index}",
                        'Soal '.($index + 1).': pilihan ganda butuh minimal 2 opsi dan tepat 1 kunci.'
                    );
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'judul.required' => 'Judul batch wajib diisi.',
            'soal.required' => 'Batch minimal berisi 1 soal.',
            'soal.*.pertanyaan.required' => 'Pertanyaan wajib diisi.',
            'soal.*.opsi.*.teks.required_without' => 'Isi teks opsi atau unggah gambar opsi.',
        ];
    }
}
