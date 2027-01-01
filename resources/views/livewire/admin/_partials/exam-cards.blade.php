{{-- Exams as cards, as Transport's (2026-12-25): the exam over its term
     and type beside an answer sheet in the status's colour; start and end; passing
     out of total; the actions. The status is plain text and a click on it still publishes / unpublishes. --}}
@include('livewire.admin._partials.class-card-styles')
@php
    // The drawing's and status's ink (Exam::currentStatus — it follows the dates on every render).
    $looks = [
        'draft' => '#6b7c76', 'published' => '#2563eb', 'upcoming' => '#b45309',
        'active' => '#0f766e', 'completed' => '#6d5bd0',
    ];
@endphp
@if ($exams->count())
    <div class="sc-grid">
        @foreach ($exams as $exam)
            @php
                $status = $exam->currentStatus();
                $ink = $looks[$status] ?? $looks['draft'];
                $graded = $exam->uses_grading_system ?? false;
                $pass = !$graded && (int) $exam->total_marks > 0 ? min(100, round((int) $exam->passing_marks / (int) $exam->total_marks * 100)) : null;
            @endphp
            <article class="sc-card go" wire:key="exam-{{ $exam->id }}" wire:click="onViewExam({{ $exam->id }})">
                <div class="sc-top">
                    <div class="sc-name">
                        <h3 title="{{ $exam->exam_name }}">{{ $exam->exam_name }}</h3>
                        <p>{{ collect([$exam->term, $examTypes[$exam->exam_type] ?? $exam->exam_type])->filter()->implode(' · ') ?: '—' }}</p>
                    </div>
                    <svg viewBox="38 6 106 92" fill="none" aria-hidden="true">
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
                </div>
                <div class="sc-figs">
                    <div>Starts <b>{{ $exam->start_date?->format('d M Y') ?? '—' }}</b></div>
                    <div>Ends <b>{{ $exam->end_date?->format('d M Y') ?? '—' }}</b></div>
                </div>
                <div class="sc-info">
                    {{-- Only an exam for some classes says so; the others are for all. --}}
                    @if (\App\Support\ExamClasses::of($exam) !== null)
                        @php $forClasses = \App\Support\ExamClasses::label($exam, $classNames); @endphp
                        <p class="truncate" title="{{ $forClasses }}">For <b>{{ $forClasses }}</b></p>
                    @endif
                    @if ($graded)
                        <p>Marked by <b>grades</b></p>
                    @else
                        <p>Passing / Total <b>{{ $exam->passing_marks ?? '—' }} / {{ $exam->total_marks ?? '—' }}</b></p>
                    @endif
                    @if ($pass !== null)
                        <div class="sc-bar" title="{{ $pass }}% to pass"><i style="width: {{ $pass }}%"></i></div>
                    @endif
                </div>
                <div class="sc-acts" wire:click.stop>
                    <button type="button" wire:click.stop="onViewExam({{ $exam->id }})" class="sc-btn sc-view" title="View" aria-label="View"><x-icon name="eye" /></button>
                    <button type="button" wire:click.stop="onEditExam({{ $exam->id }})" class="sc-btn sc-edit" title="Edit" aria-label="Edit"><x-icon name="pencil-square" /></button>
                    <button type="button" wire:click.stop="onDeleteExam({{ $exam->id }})" class="sc-btn sc-del" title="Delete" aria-label="Delete"><x-icon name="trash" /></button>
                    <button type="button" wire:click.stop="onTogglePublish({{ $exam->id }})" title="{{ $exam->is_published ? 'Click to unpublish' : 'Click to publish' }}"
                        class="sc-status" style="color: {{ $ink }}">{{ ucfirst($status) }}</button>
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
