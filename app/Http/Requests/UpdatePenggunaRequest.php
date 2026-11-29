<?php

namespace App\Http\Requests;

use App\Models\SubUnit;
use App\Models\Unit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePenggunaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');

        return $target && ($this->user()?->can('update', $target) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('id_unit') && ! $this->filled('id_sub_unit')) {
            $unit = Unit::query()->find((int) $this->input('id_unit'));
            if ($unit) {
                $subUnit = SubUnit::query()
                    ->where('id_unit', $unit->id_unit)
                    ->orderBy('id_sub_unit')
                    ->first();

                if (! $subUnit) {
                    $subUnit = SubUnit::query()->create([
                        'id_unit' => $unit->id_unit,
                        'nama_sub_unit' => 'Umum - '.$unit->nama_unit,
                        'jenis_sub_unit' => 'administrasi',
                    ]);
                }

                $this->merge(['id_sub_unit' => $subUnit->id_sub_unit]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $userId = $this->route('user')?->id_pengguna;

        return [
            // Satu akun boleh memiliki beberapa peran; id_peran adalah peran utama dan harus termasuk di dalamnya.
            'peran' => ['required', 'array', 'min:1'],
            'peran.*' => ['integer', 'distinct', Rule::exists('peran', 'id_peran')],
            'id_peran' => ['required', 'integer', Rule::in(array_map('strval', (array) $this->input('peran', [])))],
            'id_unit' => ['required', 'integer', Rule::exists('unit', 'id_unit')],
            'id_sub_unit' => [
                'required',
                'integer',
                Rule::exists('sub_unit', 'id_sub_unit')->where(
                    fn ($query) => $query->where('id_unit', $this->input('id_unit'))
                ),
            ],
            'nip' => ['nullable', 'string', 'max:30', Rule::unique('pengguna', 'nip')->ignore($userId, 'id_pengguna')],
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:100', Rule::unique('pengguna', 'email')->ignore($userId, 'id_pengguna')],
            'username' => ['required', 'string', 'max:50', Rule::unique('pengguna', 'username')->ignore($userId, 'id_pengguna')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id_peran.in' => 'Peran utama harus salah satu dari peran yang dipilih.',
            'peran.required' => 'Pilih minimal satu peran.',
            'peran.min' => 'Pilih minimal satu peran.',
        ];
    }
}
