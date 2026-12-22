{{-- One box to correct one detail ($key) of one line ($row) of an import; saved as it is left.
     From livewire.super-admin.data-import, which gives $row, $data, $fields, $classes, $box and $shown. --}}
@if ($key === 'class' || $key === 'section')
    @php $std = (int) ($data['standard_id'] ?? 0); @endphp
    <div class="flex gap-2 max-w-sm" wire:key="class-{{ $row->id }}-{{ $std }}-{{ $data['section_id'] ?? 0 }}">
        <select class="{{ $box }}" aria-label="Class" wire:change="fixClass({{ $row->id }}, $event.target.value)">
            <option value="">Select class</option>
            @foreach ($classes as $c)<option value="{{ $c['id'] }}" @selected($std === $c['id'])>{{ $c['name'] }}</option>@endforeach
        </select>
        <select class="{{ $box }}" aria-label="Section" @disabled(!$std) wire:change="fixClass({{ $row->id }}, '{{ $std }}', $event.target.value)">
            <option value="">Select section</option>
            @foreach ($classes[$std]['sections'] ?? [] as $s)<option value="{{ $s['id'] }}" @selected((int) ($data['section_id'] ?? 0) === $s['id'])>{{ $s['name'] }}</option>@endforeach
        </select>
    </div>
@elseif ($key === 'gender')
    <select class="{{ $box }} max-w-[13rem]" aria-label="Gender" wire:change="fix({{ $row->id }}, 'gender', $event.target.value)">
        <option value="">Select gender</option>
        @foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $value => $label)
            <option value="{{ $value }}" @selected(($data['gender'] ?? '') === $value && !isset(($row->errors ?? [])['gender']))>{{ $label }}</option>
        @endforeach
    </select>
@else
    <input type="text" value="{{ $shown($row, $key) }}" aria-label="{{ $fields[$key]['label'] }}" autocomplete="off"
        placeholder="{{ in_array($key, ['dob', 'date_of_admission', 'date_of_joining'], true) ? 'DD/MM/YYYY' : $fields[$key]['label'] }}"
        @if (in_array($key, ['mobile', 'emergency_contact', 'pincode', 'aadhar_no'], true)) inputmode="numeric" @endif
        class="{{ $box }} {{ isset($open) && $open ? '' : 'max-w-[16rem]' }}"
        wire:change="fix({{ $row->id }}, '{{ $key }}', $event.target.value)">
@endif
