@php
    $image = $course['image'] ?? null;
    $publicCourseUrl = route('courses.show', $course['slug']);
    $shareImage = route('courses.share-image', ['slug' => $course['slug'], 'v' => substr(sha1($image ?? $course['slug']), 0, 12)]);
    $lessonsCount = $course['lessons_count'] ?? collect($course['modules'] ?? [])->sum(fn ($module) => count($module['lessons'] ?? []));
    $skills = array_slice($course['outcomes'] ?? ['Focused study habits', 'Portfolio-ready practice', 'Confident communication'], 0, 4);
    $ctaState = $course['cta_state'] ?? 'guest';
    $academyIcon = $course['academy_icon'] ?? \App\Models\Academy::ICON_BOOK_OPEN;
    $isFree = $course['is_free'] ?? true;
    $priceAmount = (float) ($course['price_amount'] ?? 0);
    $priceTiers = $course['price_tiers'] ?? [];
    $showPriceCard = auth()->check() && ! $isFree && ($priceAmount > 0 || ! empty($priceTiers));
    $currency = $course['currency'] ?? 'RWF';
@endphp

<x-layouts.app :title="$course['title']" :description="$course['short_description'] ?? 'MK Scholars course details.'" :image="$shareImage">
    <section class="bg-white py-8 sm:py-16">
        <div class="mk-container grid gap-10 lg:grid-cols-[1.05fr_0.95fr] lg:items-center">
            <div class="min-w-0">
                <div class="flex flex-wrap gap-2">
                    @if (! empty($course['level']))
                        <x-badge tone="blue">{{ $course['level'] }}</x-badge>
                    @endif
                    @if (! empty($course['duration']))
                        <x-badge tone="gray">{{ $course['duration'] }}</x-badge>
                    @endif
                    @if ($course['offers_certificate'] ?? false)
                        <x-badge tone="green">Certificate</x-badge>
                    @endif
                    @if ($lessonsCount)
                        <x-badge tone="gray">{{ $lessonsCount }} lessons</x-badge>
                    @endif
                </div>
                <h1 class="mt-6 text-4xl font-extrabold tracking-normal text-mk-navy sm:text-5xl">{{ $course['title'] }}</h1>
                <div class="mt-4 inline-flex items-center gap-2 rounded-full bg-mk-goldSoft px-4 py-2 text-sm font-bold text-mk-navy">
                    <x-academy-icon :name="$academyIcon" class="h-4 w-4 text-mk-gold" />
                    {{ $course['academy'] }}
                </div>
                <p class="mt-6 max-w-3xl text-lg leading-8 text-slate-600">{{ $course['short_description'] ?? $course['summary'] }}</p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    @if ($ctaState === 'student_not_enrolled' && ! empty($course['id']))
                        <form method="POST" action="{{ route('courses.enroll', $course['id']) }}">
                            @csrf
                            <x-button type="submit" size="lg">Enroll Free</x-button>
                        </form>
                    @elseif ($ctaState === 'paid_not_started' && ! empty($course['id']))
                        @if (! empty($priceTiers))
                            <x-button href="#course-pricing" size="lg">Choose Payment Tier</x-button>
                        @else
                            <form method="POST" action="{{ route('courses.enroll', $course['id']) }}">
                                @csrf
                                <x-button type="submit" size="lg">Pay & Enroll</x-button>
                            </form>
                        @endif
                    @elseif ($ctaState === 'payment_pending' && ! empty($course['payment_id']))
                        <x-button :href="route('student.payments.show', $course['payment_id'])" size="lg">Payment Pending</x-button>
                    @elseif ($ctaState === 'payment_rejected' && ! empty($course['payment_id']))
                        <x-button :href="route('student.payments.show', $course['payment_id'])" size="lg">Resubmit Payment</x-button>
                    @elseif ($ctaState === 'enrolled' && ! empty($course['id']))
                        <x-button :href="route('student.courses.learn', $course['id'])" size="lg">Continue Learning</x-button>
                    @elseif ($ctaState === 'non_student')
                        <x-button :href="route('courses.show', $course['slug'])" size="lg">Open Now</x-button>
                    @else
                        <x-button :href="route('login', ['redirect' => route('courses.show', $course['slug'])])" size="lg">Login to Continue</x-button>
                        <x-button :href="route('register', ['redirect' => route('courses.show', $course['slug'])])" variant="secondary" size="lg">Register</x-button>
                    @endif
                    <x-button :href="route('courses')" variant="secondary" size="lg">Back to Courses</x-button>
                </div>
                <a href="https://wa.me/?text={{ rawurlencode($publicCourseUrl) }}" target="_blank" rel="noopener noreferrer" class="mk-focus mt-4 inline-flex rounded-sm text-sm font-bold text-mk-navy underline decoration-mk-gold underline-offset-4">Share on WhatsApp</a>
            </div>

            <div class="min-w-0 space-y-6">
                <div class="relative overflow-hidden rounded-[2rem] border border-slate-200 bg-mk-navy shadow-soft">
                    <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_left,rgba(255,196,12,0.30),transparent_34%),linear-gradient(135deg,#073653_0%,#0e4a72_56%,#102a3a_100%)]"></div>
                    @if ($image)
                        <img class="relative h-56 w-full object-contain sm:h-[440px]" src="{{ $image }}" alt="{{ $course['title'] }}">
                        <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-mk-navy/60 via-transparent to-transparent"></div>
                    @else
                        <div class="relative flex h-56 w-full items-center justify-center sm:h-[440px]">
                            <span class="flex h-24 w-24 items-center justify-center rounded-[1.75rem] border border-mk-gold/40 bg-white/10 text-mk-gold shadow-soft backdrop-blur">
                                <x-academy-icon :name="$academyIcon" class="h-12 w-12" />
                            </span>
                        </div>
                    @endif
                </div>

                @if ($showPriceCard)
                    <x-card id="course-pricing" class="-mt-14 ml-4 mr-4 relative scroll-mt-6">
                        <div class="flex flex-col gap-4">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Enrollment</p>
                                    <p class="mt-1 text-lg font-extrabold text-mk-navy">Choose your access</p>
                                </div>
                                <x-badge tone="gold">Manual payment</x-badge>
                            </div>

                            @error('tier')
                                <p class="rounded-md bg-red-50 px-3 py-2 text-sm font-bold text-red-700" role="alert">{{ $message }}</p>
                            @enderror

                            @if (! empty($priceTiers))
                                <div class="grid gap-3 @if (count($priceTiers) > 1) sm:grid-cols-2 @endif">
                                    @foreach ($priceTiers as $tierIndex => $tier)
                                        @php
                                            $isHighlight = $tierIndex === count($priceTiers) - 1 && count($priceTiers) > 1;
                                            $tierDescription = trim((string) ($tier['description'] ?? ''));
                                        @endphp
                                        <div class="rounded-lg border {{ $isHighlight ? 'border-mk-gold/40 bg-mk-goldSoft/40' : 'border-slate-200 bg-slate-50' }} p-4">
                                            <p class="text-xs font-black uppercase tracking-wide {{ $isHighlight ? 'text-mk-navy' : 'text-slate-500' }}">{{ $tier['name'] }}</p>
                                            <p class="mt-2 text-2xl font-black text-mk-navy">{{ number_format((float) $tier['amount'], 0) }} <span class="text-sm font-bold text-slate-500">{{ $currency }}</span></p>
                                            @if ($tierDescription !== '')
                                                <p class="mt-2 whitespace-pre-line text-xs leading-5 text-slate-600">{{ $tierDescription }}</p>
                                            @endif
                                            @if ($ctaState === 'paid_not_started' && ! empty($course['id']))
                                                <form method="POST" action="{{ route('courses.enroll', $course['id']) }}" class="mt-3">
                                                    @csrf
                                                    <input type="hidden" name="tier" value="{{ $tier['slug'] }}">
                                                    <x-button type="submit" size="sm" :variant="$isHighlight ? 'primary' : 'secondary'" class="w-full">Pay {{ $tier['name'] }}</x-button>
                                                </form>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <div>
                                    <p class="text-2xl font-black text-mk-navy">{{ $course['price'] }}</p>
                                    @if ($ctaState === 'paid_not_started' && ! empty($course['id']))
                                        <form method="POST" action="{{ route('courses.enroll', $course['id']) }}" class="mt-3">
                                            @csrf
                                            <x-button type="submit" class="w-full">Pay &amp; Enroll</x-button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </x-card>
                @endif

                @php
                    $startDate = $course['start_date'] ?? null;
                    $regDeadline = $course['registration_deadline'] ?? null;
                    $availableSeats = $course['available_seats'] ?? null;
                    $seatsRemaining = $course['seats_remaining'] ?? null;
                    $regOpen = $course['registration_open'] ?? null;
                    $hasSchedule = $startDate || $regDeadline || $availableSeats !== null;
                @endphp

                @if ($hasSchedule)
                    <x-card>
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-wide text-mk-gold">Schedule</p>
                                <h3 class="mt-1 text-lg font-black text-mk-navy">Session details</h3>
                            </div>
                            @if ($regOpen === false)
                                <x-badge tone="danger">Registration closed</x-badge>
                            @elseif ($regOpen === true)
                                <x-badge tone="green">Registration open</x-badge>
                            @endif
                        </div>
                        <dl class="mt-4 grid gap-4 text-sm">
                            @if ($regDeadline)
                                <div class="flex items-center justify-between gap-4 border-b border-slate-100 pb-3">
                                    <dt class="inline-flex items-center gap-2 font-bold text-slate-500">
                                        <svg class="h-4 w-4 text-mk-gold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                        Register by
                                    </dt>
                                    <dd class="font-extrabold text-mk-navy">{{ $regDeadline->format('D, M j, Y') }}</dd>
                                </div>
                            @endif
                            @if ($startDate)
                                <div class="flex items-center justify-between gap-4 border-b border-slate-100 pb-3">
                                    <dt class="inline-flex items-center gap-2 font-bold text-slate-500">
                                        <svg class="h-4 w-4 text-mk-gold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>
                                        Start date
                                    </dt>
                                    <dd class="font-extrabold text-mk-navy">{{ $startDate->format('D, M j, Y') }}</dd>
                                </div>
                            @endif
                            @if ($availableSeats !== null)
                                <div class="flex items-center justify-between gap-4">
                                    <dt class="inline-flex items-center gap-2 font-bold text-slate-500">
                                        <svg class="h-4 w-4 text-mk-gold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M21 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                        Seats
                                    </dt>
                                    <dd class="font-extrabold text-mk-navy">
                                        @if ($seatsRemaining !== null && $seatsRemaining <= 0)
                                            <span class="text-red-600">Full</span>
                                        @elseif ($seatsRemaining !== null)
                                            {{ $seatsRemaining }} / {{ $availableSeats }} remaining
                                        @else
                                            {{ $availableSeats }}
                                        @endif
                                    </dd>
                                </div>
                            @endif
                        </dl>
                    </x-card>
                @endif

                @if (($course['level'] ?? null) || ($course['duration'] ?? null) || $lessonsCount)
                    <x-card>
                        <p class="text-xs font-bold uppercase tracking-wide text-mk-gold">Course details</p>
                        <dl class="mt-4 grid gap-4 text-sm">
                            @if (! empty($course['level']))
                                <div class="flex items-center justify-between gap-4 border-b border-slate-100 pb-3">
                                    <dt class="font-bold text-slate-500">Level</dt>
                                    <dd class="font-extrabold text-mk-navy">{{ $course['level'] }}</dd>
                                </div>
                            @endif
                            @if (! empty($course['duration']))
                                <div class="flex items-center justify-between gap-4 border-b border-slate-100 pb-3">
                                    <dt class="font-bold text-slate-500">Duration</dt>
                                    <dd class="font-extrabold text-mk-navy">{{ $course['duration'] }}</dd>
                                </div>
                            @endif
                            @if ($lessonsCount)
                                <div class="flex items-center justify-between gap-4 border-b border-slate-100 pb-3">
                                    <dt class="font-bold text-slate-500">Lessons</dt>
                                    <dd class="font-extrabold text-mk-navy">{{ $lessonsCount }}</dd>
                                </div>
                            @endif
                            <div class="flex items-center justify-between gap-4">
                                <dt class="font-bold text-slate-500">Academy</dt>
                                <dd class="inline-flex items-center gap-2 font-extrabold text-mk-navy"><x-academy-icon :name="$academyIcon" class="h-4 w-4 text-mk-gold" /> {{ $course['academy'] }}</dd>
                            </div>
                        </dl>
                    </x-card>
                @endif
            </div>
        </div>
    </section>

    <section class="py-16">
        <div class="mk-container space-y-6">
            <x-section-header eyebrow="Overview" title="Course overview" description="A guided course experience with clear lessons, practice checkpoints, and outcomes students can explain." />

            <x-card>
                @if (! empty($course['rendered_full_description']))
                    <div class="mk-rich-content">{!! $course['rendered_full_description'] !!}</div>
                @elseif (! empty($course['summary']))
                    <p class="text-sm leading-7 text-slate-600">{{ $course['summary'] }}</p>
                @else
                    <p class="text-sm leading-7 text-slate-600">The full course overview will be published soon.</p>
                @endif
            </x-card>

        </div>
    </section>

    <section class="bg-white py-16">
        <div class="mk-container grid gap-5 md:grid-cols-3">
            @foreach ([['Quizzes', 'Check understanding with structured questions.'], ['Assignments', 'Build work students can review and improve.'], ['Live classes', 'Join scheduled sessions with external meeting links.']] as $preview)
                <x-card>
                    <x-badge tone="blue">{{ $preview[0] }}</x-badge>
                    <p class="mt-4 text-sm leading-6 text-slate-600">{{ $preview[1] }}</p>
                </x-card>
            @endforeach
        </div>
    </section>

    <section class="py-16">
        <div class="mk-container grid gap-8 lg:grid-cols-2">
            <x-card>
                <x-section-header eyebrow="Support" title="Instructor and student support" />
                <p class="mt-6 text-sm leading-7 text-slate-600">Students can learn through lessons, submit work, attend live sessions, and receive learning guidance as the course experience expands.</p>
            </x-card>
            <x-card>
                <x-section-header eyebrow="FAQ" title="Before you enroll" />
                <div class="mt-6 space-y-4">
                    @if ($course['offers_certificate'] ?? false)
                        <p class="text-sm leading-6 text-slate-600"><strong class="text-mk-navy">Will I get a certificate?</strong> Certificates can be issued and publicly verified after completion.</p>
                    @endif
                    <p class="text-sm leading-6 text-slate-600"><strong class="text-mk-navy">Can I preview lessons?</strong> Free preview lessons are available after opening the course.</p>
                </div>
            </x-card>
        </div>
    </section>


    <section class="bg-mk-navy py-16">
        <div class="mk-container flex flex-col gap-6 md:flex-row md:items-center md:justify-between">
            <div>
                <p class="text-sm font-bold uppercase tracking-wide text-mk-gold">Ready to begin?</p>
                <h2 class="mt-3 text-3xl font-extrabold text-white">Start learning with MK Scholars</h2>
            </div>
            <div class="flex flex-col gap-3 sm:flex-row">
                @if ($ctaState === 'student_not_enrolled' && ! empty($course['id']))
                    <form method="POST" action="{{ route('courses.enroll', $course['id']) }}">
                        @csrf
                        <x-button type="submit" size="lg">Enroll Free</x-button>
                    </form>
                @elseif ($ctaState === 'paid_not_started' && ! empty($course['id']))
                    @if (! empty($priceTiers))
                        <x-button href="#course-pricing" size="lg">Choose Payment Tier</x-button>
                    @else
                        <form method="POST" action="{{ route('courses.enroll', $course['id']) }}">
                            @csrf
                            <x-button type="submit" size="lg">Pay & Enroll</x-button>
                        </form>
                    @endif
                @elseif ($ctaState === 'payment_pending' && ! empty($course['payment_id']))
                    <x-button :href="route('student.payments.show', $course['payment_id'])" size="lg">Payment Pending</x-button>
                @elseif ($ctaState === 'payment_rejected' && ! empty($course['payment_id']))
                    <x-button :href="route('student.payments.show', $course['payment_id'])" size="lg">Resubmit Payment</x-button>
                @elseif ($ctaState === 'enrolled' && ! empty($course['id']))
                    <x-button :href="route('student.courses.learn', $course['id'])" size="lg">Continue Learning</x-button>
                @elseif ($ctaState === 'non_student')
                    <x-button :href="route('courses.show', $course['slug'])" size="lg">Open Now</x-button>
                @else
                    <x-button :href="route('login', ['redirect' => route('courses.show', $course['slug'])])" size="lg">Login to Continue</x-button>
                    <x-button :href="route('register', ['redirect' => route('courses.show', $course['slug'])])" variant="secondary" size="lg">Register</x-button>
                @endif
            </div>
        </div>
    </section>

    <section class="bg-white py-16">
        <div class="mk-container">
            <x-section-header eyebrow="Related" title="Continue exploring" />
            <div class="mt-8 grid gap-5 md:grid-cols-2">
                @foreach ($relatedCourses as $related)
                    <x-course-card :course="$related" />
                @endforeach
            </div>
        </div>
    </section>
</x-layouts.app>
