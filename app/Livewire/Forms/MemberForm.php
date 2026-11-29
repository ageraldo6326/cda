<?php

namespace App\Livewire\Forms;

use App\Models\Member;
use Illuminate\Validation\Rule;
use Livewire\Form;

class MemberForm extends Form
{
    public ?int $memberId = null;

    public string $fullName = '';

    public string $identificationNumber = '';

    public string $phone = '';

    public ?int $militaryRankId = null;

    public ?int $groupId = null;

    public function setMember(Member $member): void
    {
        $this->memberId = $member->id;
        $this->fullName = $member->full_name;
        $this->identificationNumber = $member->identification_number;
        $this->phone = $member->phone;
        $this->militaryRankId = $member->military_rank_id;
        $this->groupId = $member->group_id;
    }

    public function prepareForCreate(?int $groupId = null): void
    {
        $this->reset();
        $this->groupId = $groupId;
    }

    public function normalize(): void
    {
        $this->fullName = trim($this->fullName);
        $this->identificationNumber = Member::normalizeIdentification($this->identificationNumber);
        $this->phone = trim($this->phone);
    }

    public function duplicate(): ?Member
    {
        return Member::query()
            ->where('identification_number', $this->identificationNumber)
            ->when($this->memberId !== null, fn ($query) => $query->whereKeyNot($this->memberId))
            ->first();
    }

    public function save(): Member
    {
        $this->normalize();
        $validated = $this->validate();

        $member = $this->memberId === null
            ? new Member
            : Member::query()->findOrFail($this->memberId);

        $member->fill([
            'full_name' => $validated['fullName'],
            'identification_number' => $validated['identificationNumber'],
            'phone' => $validated['phone'],
            'military_rank_id' => $validated['militaryRankId'],
            'group_id' => $validated['groupId'],
        ])->save();

        $this->memberId = $member->id;

        return $member;
    }

    /** @return array<string, list<mixed>> */
    protected function rules(): array
    {
        return [
            'fullName' => ['required', 'string', 'max:255'],
            'identificationNumber' => [
                'required',
                'regex:/\A\d{11}\z/',
                Rule::unique(Member::class, 'identification_number')->ignore($this->memberId),
            ],
            'phone' => ['required', 'string', 'max:30'],
            'militaryRankId' => ['required', 'integer', Rule::exists('military_ranks', 'id')],
            'groupId' => ['nullable', 'integer', Rule::exists('groups', 'id')],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'fullName.required' => 'El nombre completo es obligatorio.',
            'identificationNumber.required' => 'La cédula es obligatoria.',
            'identificationNumber.regex' => 'La cédula debe contener 11 dígitos.',
            'identificationNumber.unique' => 'Ya existe un miembro con esta cédula.',
            'phone.required' => 'El teléfono es obligatorio.',
            'militaryRankId.required' => 'Selecciona un rango.',
            'militaryRankId.exists' => 'El rango seleccionado ya no está disponible.',
            'groupId.exists' => 'El grupo seleccionado ya no está disponible.',
        ];
    }
}
