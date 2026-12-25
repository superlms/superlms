{{-- Transport → Drivers as cards beside Routes' (2026-12-25): the vehicle of the
     driver's first route on top with the driver's photo (a click shows it large)
     over it; then the name and vehicle number, mobile, licence and experience,
     every route driven, and the actions. The dot turns the driver on or off. --}}
@include('livewire.admin._partials.art-card-styles')
@if ($drivers->count())
    <div class="sc-grid">
        @foreach ($drivers as $d)
            @php
                $name = $d->user->name ?? '—';
                $type = $d->transportations->pluck('vehicle_type')->filter()->first();
                $routes = $d->transportations->map(fn ($r) => $r->route_name . ($r->vehicle_type ? ' · ' . $r->vehicle_type : ''))->implode(', ');
            @endphp
            <article class="sc-card go {{ $d->is_active ? '' : 'tc-off' }}" wire:key="driver-{{ $d->id }}" wire:click="viewDriver({{ $d->id }})">
                <div class="tc-art dc-art" style="--tc: {{ \App\Livewire\Admin\Transport::VEHICLE_TINTS[$type] ?? ($type ? '#ece9fb' : '#eef4f2') }}">
                    <span class="tc-chip">{{ $drivers->firstItem() + $loop->index }}</span>
                    @if ($type)
                        @include('livewire.admin._partials.vehicle-art', ['type' => $type])
                    @endif
                </div>
                <div class="dc-face">
                    @if ($d->image)
                        <img src="{{ $d->image }}" alt="" wire:click.stop="showDriverPhoto({{ $d->id }})" title="View photo">
                    @else
                        <span aria-hidden="true">{{ mb_strtoupper(mb_substr($d->user->name ?? 'D', 0, 1)) }}</span>
                    @endif
                </div>
                <div class="sc-head" style="padding-top: 8px">
                    <div class="sc-name">
                        <h3 title="{{ $name }}">{{ $name }}</h3>
                        <p>{{ $d->vehicle_no ?: 'No vehicle number' }}</p>
                    </div>
                </div>
                <div class="tc-times">
                    <div>Mobile <b>{{ $d->phone ?: '—' }}</b></div>
                    <div>Experience <b>{{ (int) $d->experience_years > 0 ? (int) $d->experience_years . ' ' . \Illuminate\Support\Str::plural('year', (int) $d->experience_years) : '—' }}</b></div>
                </div>
                <div class="tc-seats">
                    <p class="truncate" title="{{ $d->license_no }}">License: <b>{{ $d->license_no ?: '—' }}</b></p>
                    <p class="dc-routes" title="{{ $routes }}">Routes: <b>{{ $routes ?: 'None yet' }}</b></p>
                </div>
                <div class="sc-acts" wire:click.stop>
                    <button type="button" wire:click.stop="toggleDriverStatus({{ $d->id }})" class="tc-dotbtn" title="{{ $d->is_active ? 'Active' : 'Inactive' }}" aria-label="{{ $d->is_active ? 'Active — turn off' : 'Inactive — turn on' }}">
                        <span class="sc-dot {{ $d->is_active ? 'bg-green-500' : 'bg-red-500' }}"></span>
                    </button>
                    <button type="button" wire:click.stop="viewDriver({{ $d->id }})" class="sc-btn sc-view" title="View" aria-label="View"><x-icon name="eye" /></button>
                    <button type="button" wire:click.stop="editDriver({{ $d->id }})" class="sc-btn sc-edit" title="Edit" aria-label="Edit"><x-icon name="pencil-square" /></button>
                    <button type="button" wire:click.stop="confirmDeleteDriver({{ $d->id }})" class="sc-btn sc-del" title="Delete" aria-label="Delete"><x-icon name="trash" /></button>
                </div>
            </article>
        @endforeach
    </div>
    @if ($drivers->hasPages())
        <div class="mt-4">{{ $drivers->links() }}</div>
    @endif
@else
    <div class="bg-white rounded-xl border border-gray-200 px-4 py-16 text-center">
        <p class="text-sm font-medium text-gray-600">No drivers found</p>
        <button type="button" wire:click="createDriver" class="text-sm text-blue-600 hover:underline mt-1">Add the first driver →</button>
    </div>
@endif
