<?php

namespace App\Http\Requests;

class UpdatePetRequest extends StorePetRequest
{
    public function authorize(): bool
    {
        $this->user()->pets()->findOrFail($this->route('pet'));

        return true;
    }

    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'medication_notes' => ['nullable', 'string'],
        ]);
    }

    public function attributes(): array
    {
        return array_merge(parent::attributes(), ['medication_notes' => '投薬メモ']);
    }
}
