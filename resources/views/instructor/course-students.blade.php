<x-dashboard-layout role="instructor" :title="$course->title.' Students'" description="Track student performance in this course.">
    <section class="bg-white py-16">
        <div class="mk-container">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <x-section-header eyebrow="Students" :title="$course->title" description="Track lesson progress, quiz scores, and assignment grading." />
                <x-button :href="route('instructor.courses.show', $course)" variant="secondary">Back to Course</x-button>
            </div>

            @include('instructor.partials.nav')

            <x-card class="mt-10 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-bold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Student</th>
                                <th class="px-4 py-3">Email</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Lesson progress</th>
                                <th class="px-4 py-3">Quizzes</th>
                                <th class="px-4 py-3">Assignments</th>
                                <th class="px-4 py-3">Enrolled</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($enrollments as $item)
                                <tr>
                                    <td class="px-4 py-3 font-bold text-mk-navy">{{ $item['student']->name }}</td>
                                    <td class="px-4 py-3 text-slate-600">{{ $item['student']->email }}</td>
                                    <td class="px-4 py-3"><x-badge tone="gray">{{ $item['enrollment']->status }}</x-badge></td>
                                    <td class="px-4 py-3 font-bold text-mk-navy">{{ $item['progress'] }}%</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">
                                        {{ $item['quizzes_assessed'] }} scored
                                        @if ($item['best_quiz_score'] !== null)
                                            <span class="block text-xs">Best score {{ $item['best_quiz_score'] }}%</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $item['assignments_graded'] }}/{{ $item['assignments_submitted'] }} graded</td>
                                    <td class="px-4 py-3 text-slate-600">{{ $item['enrollment']->enrolled_at?->format('M j, Y') ?? 'N/A' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-6 text-sm text-slate-600">No enrolled students found for this course.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
    </section>
</x-dashboard-layout>

