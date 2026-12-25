{{-- Exams as cards, as Transport's (2026-12-25): a drawing of an answer sheet
     beside the first day on a calendar leaf, tinted by status; the exam over
     its term and type, start and end, passing out of total, the actions.
     The status is plain text and a click on it still publishes / unpublishes. --}}
@include('livewire.admin._partials.art-card-styles')
@php
    // Card tint and ink by status (Exam::currentStatus — it follows the dates on every render).
    $looks = [
        'draft' => ['#eef1f0', '#6b7c76'], 'published' => ['#e1edff', '#2563eb'], 'upcoming' => ['#fff4d1', '#b45309'],
        'active' => ['#dcf5f0', '#0f766e'], 'completed' => ['#ece9fb', '#6d5bd0'],
    ];
@endphp
@if ($exams->count())
    <div class="sc-grid">
        @foreach ($exams as $exam)
            @php
                $status = $exam->currentStatus();
                [$tint, $ink] = $looks[$status] ?? $looks['draft'];
                $graded = $exam->uses_grading_system ?? false;
                $pass = !$graded && (int) $exam->total_marks > 0 ? min(100, round((int) $exam->passing_marks / (int) $exam->total_marks * 100)) : null;
            @endphp
            <article class="sc-card go" wire:key="exam-{{ $exam->id }}" wire:click="onViewExam({{ $exam->id }})">
                <div class="tc-art ec-art" style="--tc: {{ $tint }}; --ink: {{ $ink }}">
                    <svg viewBox="0 0 150 100" fill="none" aria-hidden="true">
                        <rect x="44" y="12" width="66" height="84" rx="6" fill="#fff" stroke="#dfe7e4" transform="rotate(-6 77 54)" />
                        <rect x="46" y="10" width="66" height="86" rx="6" fill="#fff" stroke="#dfe7e4" />
                        <rect x="54" y="19" width="30" height="5" rx="2.5" fill="{{ $ink }}" /><circle cx="101" cy="22" r="6" fill="{{ $ink }}" opacity=".18" />
                        @foreach ([38, 53, 68] as $y)
                            <circle cx="58" cy="{{ $y }}" r="4" fill="{{ $ink }}" opacity=".22" />
                            <path d="M56 {{ $y }}l1.6 1.8 3-3.6" stroke="{{ $ink }}" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                            <rect x="67" y="{{ $y - 4 }}" width="36" height="3" rx="1.5" fill="#d5dedb" /><rect x="67" y="{{ $y + 1.5 }}" width="24" height="3" rx="1.5" fill="#e6ecea" />
                        @endforeach
                        <g transform="rotate(38 122 66)"><rect x="118" y="36" width="8" height="46" rx="1.5" fill="#f7b500" /><rect x="118" y="33" width="8" height="7" rx="2" fill="#ef8a8a" /><path d="M118 82h8l-4 9z" fill="#f3d9b1" /><path d="M120.7 88l1.3 3 1.3-3z" fill="#2b2b2b" /></g>
                    </svg>
                    @if ($exam->start_date)
                        <span class="ec-day" aria-hidden="true"><i>{{ $exam->start_date->format('M') }}</i>{{ $exam->start_date->format('d') }}</span>
                    @endif
                </div>
                <div class="sc-head">
                    <div class="sc-name">
                        <h3 title="{{ $exam->exam_name }}">{{ $exam->exam_name }}</h3>
                        <p>{{ collect([$exam->term, $examTypes[$exam->exam_type] ?? $exam->exam_type])->filter()->implode(' · ') ?: '—' }}</p>
                    </div>
                    <button type="button" wire:click.stop="onTogglePublish({{ $exam->id }})" title="{{ $exam->is_published ? 'Click to unpublish' : 'Click to publish' }}"
                        class="ec-status" style="color: {{ $ink }}">{{ ucfirst($status) }}</button>
                </div>
                <div class="tc-times">
                    <div>Starts <b>{{ $exam->start_date?->format('d M Y') ?? '—' }}</b></div>
                    <div>Ends <b>{{ $exam->end_date?->format('d M Y') ?? '—' }}</b></div>
                </div>
                <div class="tc-seats">
                    @if ($graded)
                        <p>Marked by <b>grades</b></p>
                    @else
                        <p>Passing / Total <b>{{ $exam->passing_marks ?? '—' }} / {{ $exam->total_marks ?? '—' }}</b></p>
                    @endif
                    @if ($pass !== null)
                        <div class="tc-bar" title="{{ $pass }}% to pass"><i style="width: {{ $pass }}%"></i></div>
                    @endif
                </div>
                <div class="sc-acts" wire:click.stop>
                    <button type="button" wire:click.stop="onViewExam({{ $exam->id }})" class="sc-btn sc-view" title="View" aria-label="View"><x-icon name="eye" /></button>
                    <button type="button" wire:click.stop="onEditExam({{ $exam->id }})" class="sc-btn sc-edit" title="Edit" aria-label="Edit"><x-icon name="pencil-square" /></button>
                    <button type="button" wire:click.stop="onDeleteExam({{ $exam->id }})" class="sc-btn sc-del" title="Delete" aria-label="Delete"><x-icon name="trash" /></button>
                </div>
            </article>
        @endforeach
    </div>
    @if ($exams->hasPages())
        <div class="mt-4">{{ $exams->links() }}</div>
    @endif
@else
    <div class="bg-white rounded-xl border border-gray-200 px-4 py-16 text-center">
        <p class="text-sm font-semibold text-gray-800">No exams found</p>
        <p class="text-xs text-gray-400 mt-1">Create your first exam using the button above.</p>
    </div>
@endif
