{{--
    A manager sets the order's status by hand (ManualStatus): the whole
    journey, the step it is on, and what each change brings with it before
    the press that makes it.
--}}
@if ($manual !== null && $manual['finished'])
    <p class="sbb-moves-note">
        <x-filament::icon icon="heroicon-m-lock-closed" class="sbb-move-icon" />
        {{ $t('manual.finished') }}
    </p>
@elseif ($manual !== null)
    @php($nothingElse = ! $offered['accept'] && ! $offered['next'])
    @php($now = collect($manual['steps'])->firstWhere('state', 'now')['label'] ?? $sheet['status_label'])
    <section
        class="sbb-manual"
        wire:key="manual-{{ $sheet['id'] }}-{{ $sheet['status'] }}"
        x-data="{ open: @js($nothingElse), to: null, reason: null }"
        x-bind:class="open && 'is-open'"
        aria-label="{{ $t('manual.title') }}"
    >
        <button type="button" class="sbb-manual-head" x-on:click="open = ! open; to = null" x-bind:aria-expanded="open ? 'true' : 'false'">
            <span>
                <span class="sbb-moves-kicker">{{ $t('manual.title') }}</span>
                <span class="sbb-manual-now">{{ $now }}</span>
            </span>
            <span class="sbb-manual-toggle">
                <span x-text="open ? @js($t('manual.close')) : @js($t('manual.open'))">{{ $nothingElse ? $t('manual.close') : $t('manual.open') }}</span>
                <x-filament::icon icon="heroicon-m-chevron-down" class="sbb-manual-chevron" />
            </span>
        </button>

        <div x-show="open" @if (! $nothingElse) x-cloak @endif class="sbb-manual-body">
            <p class="sbb-moves-hint">{{ $t('manual.hint') }}</p>
            <ol class="sbb-steps">
                @foreach ($manual['steps'] as $step)
                    <li class="sbb-step is-{{ $step['state'] }}" x-bind:class="to === '{{ $step['to'] }}' && 'is-picked'">
                        <button
                            type="button"
                            class="sbb-step-btn"
                            @if ($step['can'])
                                x-on:click="to = to === '{{ $step['to'] }}' ? null : '{{ $step['to'] }}'"
                                x-bind:aria-expanded="to === '{{ $step['to'] }}' ? 'true' : 'false'"
                            @else
                                disabled
                            @endif
                            @if ($step['state'] === 'now') aria-current="step" @endif
                        >
                            <span class="sbb-step-dot" aria-hidden="true">
                                @if ($step['state'] === 'done')
                                    <x-filament::icon icon="heroicon-m-check" class="sbb-step-check" />
                                @endif
                            </span>
                            <span class="sbb-step-label">{{ $step['label'] }}</span>
                            @if ($step['state'] === 'now')
                                <span class="sbb-step-now">{{ $t('manual.now') }}</span>
                            @endif
                        </button>
                        @if ($step['blocked'])
                            <p class="sbb-step-blocked">{{ $step['blocked'] }}</p>
                        @endif
                        @if ($step['can'])
                            <div x-show="to === '{{ $step['to'] }}'" x-cloak class="sbb-step-confirm">
                                <p class="sbb-moves-title">{{ $t('manual.from_to', ['from' => $now, 'to' => $step['label']]) }}</p>
                                <ul class="sbb-effects">
                                    @foreach ($step['effects'] as $line)
                                        <li>{{ $line }}</li>
                                    @endforeach
                                </ul>
                                <div class="sbb-moves-row">
                                    <button
                                        type="button"
                                        class="sbb-move sbb-move--primary"
                                        wire:click="setStatus('{{ $step['to'] }}', '{{ $sheet['status'] }}')"
                                        wire:loading.attr="disabled"
                                        wire:target="setStatus"
                                    >
                                        <span wire:loading.remove wire:target="setStatus">{{ $t($step['back'] ? 'manual.confirm_back' : 'manual.confirm', ['status' => $step['label']]) }}</span>
                                        <span wire:loading wire:target="setStatus">{{ $t('actions.working') }}</span>
                                    </button>
                                    <button type="button" class="sbb-move sbb-move--ghost" x-on:click="to = null">{{ $t('actions.back') }}</button>
                                </div>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ol>

            {{-- The way out that isn't a step: not delivered, or cancelled. --}}
            @if ($manual['end'])
                @php($end = $manual['end'])
                <button type="button" class="sbb-move-link" x-show="to !== 'end'" x-on:click="to = 'end'; reason = null">{{ $t('manual.end.'.$end['to']) }}</button>
                <div x-show="to === 'end'" x-cloak class="sbb-step-confirm">
                    <p class="sbb-moves-title">{{ $t('manual.end.'.$end['to'].'_title') }}</p>
                    <div class="sbb-moves-chips" role="radiogroup" aria-label="{{ $t('manual.end.'.$end['to'].'_title') }}">
                        @foreach ($end['reasons'] as $reason)
                            <button
                                type="button"
                                role="radio"
                                class="sbb-move-chip sbb-move-chip--reason"
                                x-on:click="reason = '{{ $reason }}'"
                                x-bind:aria-checked="reason === '{{ $reason }}' ? 'true' : 'false'"
                            >{{ $t('actions.reasons.'.$reason) }}</button>
                        @endforeach
                    </div>
                    <ul class="sbb-effects">
                        @foreach ($end['effects'] as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                    <div class="sbb-moves-row">
                        <button
                            type="button"
                            class="sbb-move sbb-move--danger"
                            x-bind:disabled="reason === null"
                            x-on:click="$wire.setStatus('{{ $end['to'] }}', '{{ $sheet['status'] }}', reason)"
                            wire:loading.attr="disabled"
                            wire:target="setStatus"
                        >
                            <span wire:loading.remove wire:target="setStatus">{{ $t('manual.end.'.$end['to'].'_confirm') }}</span>
                            <span wire:loading wire:target="setStatus">{{ $t('actions.working') }}</span>
                        </button>
                        <button type="button" class="sbb-move sbb-move--ghost" x-on:click="to = null">{{ $t('actions.back') }}</button>
                    </div>
                </div>
            @endif
        </div>
    </section>
@endif
