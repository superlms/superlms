{{-- Transport → Routes as cards in the Classes page's look (2026-12-25): a card
     for every vehicle of a route — the same route run by a Bus and a Van is
     two, each with its own driver, students and status. On top a drawing of
     the vehicle; then the route, its fare a month and for the year, the
     driver, pickup and drop, the riders against the seats, and the actions.
     The dot in the actions still turns the route on or off. --}}
@include('livewire.admin._partials.art-card-styles')
@if ($transportations->count())
    <div class="sc-grid">
        @foreach ($transportations as $t)
            @php $full = $t->capacity > 0 && $t->students >= $t->capacity; @endphp
            <article class="sc-card go {{ $t->is_active ? '' : 'tc-off' }}" wire:key="route-{{ $t->key }}" wire:click="viewRouteRow({{ $t->key }})">
                <div class="tc-art" style="--tc: {{ \App\Livewire\Admin\Transport::VEHICLE_TINTS[$t->vehicle_type] ?? '#ece9fb' }}">
                    <span class="tc-chip">{{ $t->vehicle_type ?: 'Vehicle' }}</span>
                    @include('livewire.admin._partials.vehicle-art', ['type' => $t->vehicle_type])
                </div>
                <div class="sc-head">
                    <div class="sc-name">
                        <h3 title="{{ $t->route_name }}">{{ $t->route_name }}</h3>
                        <p>{{ $t->is_active ? 'Running' : 'Not running' }}</p>
                    </div>
                    <div class="tc-fare">
                        <p><b>₹{{ number_format($t->monthly_fee, 0) }}</b> / month</p>
                        <p>₹{{ number_format($this->annualFee($t->monthly_fee), 0) }} · {{ $billableMonths }} months</p>
                    </div>
                </div>
                <div class="tc-driver">
                    @if ($t->driver_name)
                        @if ($t->driver?->image)
                            <img src="{{ $t->driver->image }}" alt="" wire:click.stop="showDriverPhoto({{ $t->driver->id }})" title="View photo">
                        @else
                            <span class="tc-face" aria-hidden="true">{{ mb_strtoupper(mb_substr($t->driver_name, 0, 1)) }}</span>
                        @endif
                        <div class="min-w-0">
                            <p class="tc-dn" title="{{ $t->driver_name }}">{{ $t->driver_name }}</p>
                            <p>{{ collect([$t->vehicle_no, $t->driver?->phone])->filter()->implode(' · ') ?: 'Driver' }}</p>
                        </div>
                    @else
                        <span class="tc-face" style="background:#f3f5f4;color:#a3aeaa" aria-hidden="true">–</span>
                        <p>No driver assigned</p>
                    @endif
                </div>
                <div class="tc-times">
                    <div>Pickup <b>{{ $t->pickup_time ?: '—' }}</b></div>
                    <div>Drop <b>{{ $t->drop_time ?: '—' }}</b></div>
                </div>
                <div class="tc-seats">
                    <p><b>{{ number_format($t->students) }}</b> {{ $t->students === 1 ? 'student' : 'students' }}@if ($t->capacity > 0) of <b>{{ number_format($t->capacity) }}</b> seats @endif</p>
                    @if ($t->capacity > 0)
                        <div class="tc-bar {{ $full ? 'full' : '' }}"><i style="width: {{ min(100, round($t->students / $t->capacity * 100)) }}%"></i></div>
                    @endif
                </div>
                <div class="sc-acts" wire:click.stop>
                    <button type="button" wire:click.stop="toggleRouteRowStatus({{ $t->key }})" class="tc-dotbtn" title="{{ $t->is_active ? 'Active' : 'Inactive' }}" aria-label="{{ $t->is_active ? 'Active — turn off' : 'Inactive — turn on' }}">
                        <span class="sc-dot {{ $t->is_active ? 'bg-green-500' : 'bg-red-500' }}"></span>
                    </button>
                    <button type="button" wire:click.stop="viewRouteRow({{ $t->key }})" class="sc-btn sc-view" title="View" aria-label="View"><x-icon name="eye" /></button>
                    <button type="button" wire:click.stop="editRouteRow({{ $t->key }})" class="sc-btn sc-edit" title="Edit" aria-label="Edit"><x-icon name="pencil-square" /></button>
                    <button type="button" wire:click.stop="confirmDeleteRouteRow({{ $t->key }})" class="sc-btn sc-del" title="Delete" aria-label="Delete"><x-icon name="trash" /></button>
                </div>
            </article>
        @endforeach
    </div>
    @if ($transportations->hasPages())
        <div class="mt-4">{{ $transportations->links() }}</div>
    @endif
@else
    <div class="bg-white rounded-xl border border-gray-200 px-4 py-16 text-center">
        <p class="text-sm font-medium text-gray-600">No routes found</p>
        <button type="button" wire:click="createTransport" class="text-sm text-blue-600 hover:underline mt-1">Add the first route →</button>
    </div>
@endif
