<?php

namespace Tests\Feature;

use App\Models\Academy;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinalCourseTestTest extends TestCase
{
    use RefreshDatabase;

    public function test_instructor_can_create_final_test_for_owned_course(): void
    {
        [$instructor, $course] = $this->courseScenario();

        $this->actingAs($instructor)
            ->post(route('instructor.final-tests.store', $course), [
                'camera_monitoring' => '1',
                'title' => 'Final Test',
                'description' => 'Complete this final test at the end of the course.',
                'passing_score' => 75,
                'time_limit_minutes' => 30,
                'max_attempts' => 2,
                'status' => Quiz::STATUS_DRAFT,
                'publish_quiz' => 1,
                'question_text' => 'Which answer completes the course?',
                'question_type' => QuizQuestion::TYPE_SINGLE_CHOICE,
                'points' => 3,
                'question_status' => QuizQuestion::STATUS_PUBLISHED,
                'options' => [
                    ['option_text' => 'Correct answer'],
                    ['option_text' => 'Incorrect answer'],
                ],
                'correct_option_index' => 0,
            ])
            ->assertRedirect();

        $finalTest = Quiz::query()->where('course_id', $course->id)->where('quiz_type', Quiz::TYPE_FINAL_TEST)->firstOrFail();

        $this->assertTrue($finalTest->camera_monitoring);
        $this->assertNull($finalTest->lesson_id);
        $this->assertSame('Final Test', $finalTest->title);
        $this->assertSame(75, $finalTest->passing_score);
        $this->assertSame(30, $finalTest->time_limit_minutes);
        $this->assertSame(2, $finalTest->max_attempts);
        $this->assertSame(Quiz::STATUS_PUBLISHED, $finalTest->status);
        $this->assertDatabaseHas('quiz_questions', [
            'quiz_id' => $finalTest->id,
            'question_text' => 'Which answer completes the course?',
            'points' => 3,
        ]);
        $this->assertSame(2, $finalTest->questions()->firstOrFail()->options()->count());
    }

    public function test_instructor_cannot_create_final_test_for_another_instructors_course(): void
    {
        [, $course] = $this->courseScenario();
        $otherInstructor = $this->approvedUser(User::ROLE_INSTRUCTOR, 'wrong-final-owner@example.test');

        $this->actingAs($otherInstructor)
            ->post(route('instructor.final-tests.store', $course), [
                'title' => 'Blocked Final Test',
                'passing_score' => 50,
                'status' => Quiz::STATUS_DRAFT,
            ])
            ->assertForbidden();
    }

    public function test_instructor_can_add_questions_to_final_test(): void
    {
        [$instructor, $course] = $this->courseScenario();
        $finalTest = $this->finalTest($course);

        $this->actingAs($instructor)
            ->post(route('instructor.quizzes.questions.store', $finalTest), [
                'question_text' => 'Select both correct answers.',
                'question_type' => QuizQuestion::TYPE_MULTIPLE_CHOICE,
                'points' => 2,
                'question_status' => QuizQuestion::STATUS_PUBLISHED,
                'options' => [
                    ['option_text' => 'Correct A'],
                    ['option_text' => 'Wrong'],
                    ['option_text' => 'Correct B'],
                ],
                'correct_option_indexes' => [0, 2],
            ])
            ->assertRedirect();

        $question = $finalTest->questions()->firstOrFail();

        $this->assertSame(3, $question->options()->count());
        $this->assertSame(2, $question->options()->where('is_correct', true)->count());
    }

    public function test_final_test_appears_in_student_learning_workspace_and_uses_guided_mode(): void
    {
        [, $course] = $this->courseScenario();
        $student = $this->enrolledStudent($course);
        $finalTest = $this->finalTest($course);
        $this->singleChoiceQuestion($finalTest);

        $this->actingAs($student)
            ->get(route('student.courses.learn', $course))
            ->assertOk()
            ->assertSee('Final Test')
            ->assertSee('Start Test');

        $this->actingAs($student)
            ->get(route('student.quizzes.show', $finalTest))
            ->assertOk()
            ->assertSee('Timer starts only after you press Start Test')
            ->assertSee('Start Test')
            ->assertDontSee('Start Quiz')
            ->assertDontSee('Correct answer:');
    }

    public function test_sustained_face_incident_stops_attempt_notifies_owner_and_requires_owner_to_resume(): void
    {
        [$instructor, $course] = $this->courseScenario();
        $student = $this->enrolledStudent($course);
        $quiz = $this->finalTest($course);
        $this->singleChoiceQuestion($quiz);
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $student->id, 'camera_monitoring' => true, 'integrity_auto_stop' => true, 'started_at' => now(), 'expires_at' => now()->addMinutes(30), 'status' => QuizAttempt::STATUS_IN_PROGRESS]);
        $url = route('student.monitoring.store', $attempt);
        $event = ['event_key' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'no_face', 'duration_seconds' => 9];
        $this->actingAs($student)->postJson($url, $event)->assertNoContent();
        $this->assertNull($attempt->fresh()->integrity_stopped_at);
        $event['event_key'] = (string) \Illuminate\Support\Str::uuid();
        $event['duration_seconds'] = 10;
        $this->postJson($url, $event)->assertOk()->assertJson(['stopped' => true]);
        $this->postJson($url, $event)->assertOk();
        $this->assertNotNull($attempt->fresh()->integrity_stopped_at);
        $this->assertNull($attempt->fresh()->submitted_at);
        $this->assertSame(QuizAttempt::STATUS_IN_PROGRESS, $attempt->fresh()->status);
        $this->assertSame(1, \App\Models\AppNotification::where('user_id', $instructor->id)->where('category', 'quiz')->count());
        $this->get(route('student.quizzes.question', ['quiz' => $quiz, 'attempt' => $attempt, 'questionIndex' => 0]))->assertOk()->assertSee('Your final test has been stopped');
        $this->post(route('student.quizzes.answer', ['quiz' => $quiz, 'attempt' => $attempt, 'questionIndex' => 0]), [])->assertStatus(423);
        $this->post(route('student.quizzes.finish', ['quiz' => $quiz, 'attempt' => $attempt]))->assertStatus(423);
        $resume = route('instructor.supervision.resume', $attempt);
        $this->post($resume)->assertForbidden();
        $other = $this->approvedUser(User::ROLE_INSTRUCTOR, 'other-supervisor@example.test');
        $this->actingAs($other)->post($resume)->assertForbidden();
        $expiry = $attempt->fresh()->expires_at->timestamp;
        $this->travel(2)->minutes();
        $this->actingAs($instructor)->post($resume)->assertRedirect();
        $this->assertNull($attempt->fresh()->integrity_stopped_at);
        $this->assertGreaterThanOrEqual($expiry + 119, $attempt->fresh()->expires_at->timestamp);
        $this->actingAs($student)->postJson($url, $event)->assertNoContent();
        $this->assertNull($attempt->fresh()->integrity_stopped_at);
        $this->assertSame(1, \App\Models\AppNotification::where('user_id', $instructor->id)->where('category', 'quiz')->count());
    }

    public function test_one_persistent_warning_then_phone_stop_notifies_instructor(): void
    {
        [$instructor, $course] = $this->courseScenario();
        $student = $this->enrolledStudent($course);
        $quiz = $this->finalTest($course);
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $student->id, 'camera_monitoring' => true, 'integrity_auto_stop' => true, 'supervision_object_checks' => true, 'started_at' => now(), 'status' => QuizAttempt::STATUS_IN_PROGRESS]);
        $url = route('student.monitoring.store', $attempt);
        $warning = ['event_key' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'warning_phone', 'duration_seconds' => 3];
        $this->actingAs($student)->postJson($url, $warning)->assertOk()->assertJson(['warning_used' => true]);
        $warned = $attempt->fresh()->supervision_warned_at;
        $warning['event_key'] = (string) \Illuminate\Support\Str::uuid();
        $warning['type'] = 'warning_book';
        $this->postJson($url, $warning)->assertOk()->assertJson(['warning_used' => true]);
        $this->assertSame(1, $attempt->monitoringEvents()->where('type', 'like', 'warning_%')->count());
        $this->assertEquals($warned, $attempt->fresh()->supervision_warned_at);
        $this->assertNull($attempt->fresh()->integrity_stopped_at);
        $this->postJson($url, ['event_key' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'phone_detected', 'duration_seconds' => 8])->assertOk()->assertJson(['stopped' => true]);
        $this->assertSame('phone_detected', $attempt->fresh()->integrity_stop_reason);
        $this->assertSame(1, \App\Models\AppNotification::where('user_id', $instructor->id)->where('category', 'quiz')->count());
    }

    public function test_hidden_tab_stops_only_attempts_with_strict_visibility_policy(): void
    {
        [$instructor, $course] = $this->courseScenario();
        $student = $this->enrolledStudent($course); $quiz = $this->finalTest($course);
        $attempt = QuizAttempt::create(['quiz_id'=>$quiz->id,'user_id'=>$student->id,'camera_monitoring'=>true,'integrity_auto_stop'=>true,'supervision_strict_visibility'=>false,'started_at'=>now(),'status'=>QuizAttempt::STATUS_IN_PROGRESS]);
        $url = route('student.monitoring.store', $attempt);
        $data = ['event_key'=>(string) \Illuminate\Support\Str::uuid(),'type'=>'tab_hidden','duration_seconds'=>0];
        $this->actingAs($student)->postJson($url,$data)->assertNoContent();
        $this->assertNull($attempt->fresh()->integrity_stopped_at);
        $attempt->update(['supervision_strict_visibility'=>true]);
        $data['event_key'] = (string) \Illuminate\Support\Str::uuid();
        $this->postJson($url,$data)->assertOk()->assertJson(['stopped'=>true]);
        $this->assertSame('tab_hidden',$attempt->fresh()->integrity_stop_reason);
        $this->assertSame(1, \App\Models\AppNotification::where('user_id',$instructor->id)->where('category','quiz')->count());
    }

    public function test_scene_reference_is_immutable_and_new_object_stops_for_review(): void
    {
        [$instructor,$course] = $this->courseScenario(); $student=$this->enrolledStudent($course); $quiz=$this->finalTest($course);
        $attempt=QuizAttempt::create(['quiz_id'=>$quiz->id,'user_id'=>$student->id,'camera_monitoring'=>true,'integrity_auto_stop'=>true,'supervision_new_objects'=>true,'started_at'=>now(),'status'=>QuizAttempt::STATUS_IN_PROGRESS]);
        $url=route('student.monitoring.store',$attempt); $this->actingAs($student);
        $data=['event_key'=>(string) \Illuminate\Support\Str::uuid(),'type'=>'object_baseline','duration_seconds'=>0,'baseline_labels'=>[]];
        $this->postJson($url,$data)->assertOk()->assertJson(['baseline_labels'=>[]]);
        $data['event_key']=(string) \Illuminate\Support\Str::uuid(); $data['baseline_labels']=['chair','remote'];
        $this->postJson($url,$data)->assertOk()->assertJson(['baseline_labels'=>[]]);
        $this->postJson($url,['event_key'=>(string) \Illuminate\Support\Str::uuid(),'type'=>'new_object_detected','duration_seconds'=>8])->assertOk()->assertJson(['stopped'=>true]);
        $this->assertSame('new_object_detected',$attempt->fresh()->integrity_stop_reason);
        $this->assertSame(1, \App\Models\AppNotification::where('user_id',$instructor->id)->where('category','quiz')->count());
    }

    public function test_focus_and_reported_capture_shortcuts_stop_only_guarded_attempts_and_notify(): void
    {
        [$instructor,$course]=$this->courseScenario(); $student=$this->enrolledStudent($course); $quiz=$this->finalTest($course);
        $this->actingAs($student);
        foreach (['window_focus_lost','capture_shortcut'] as $type) {
            $attempt=QuizAttempt::create(['quiz_id'=>$quiz->id,'user_id'=>$student->id,'camera_monitoring'=>true,'integrity_auto_stop'=>true,'started_at'=>now(),'status'=>QuizAttempt::STATUS_IN_PROGRESS]);
            $url=route('student.monitoring.store',$attempt);
            $event=['event_key'=>(string) \Illuminate\Support\Str::uuid(),'type'=>$type,'duration_seconds'=>0];
            $this->postJson($url,$event)->assertNoContent();
            $this->assertNull($attempt->fresh()->integrity_stopped_at);
            $attempt->update(['supervision_focus_guard'=>true]); $event['event_key']=(string) \Illuminate\Support\Str::uuid();
            $this->postJson($url,$event)->assertOk()->assertJson(['stopped'=>true]);
            $this->postJson($url,$event)->assertOk();
            $this->assertSame($type,$attempt->fresh()->integrity_stop_reason);
            $this->assertNull($attempt->fresh()->submitted_at);
        }
        $this->assertSame(2, \App\Models\AppNotification::where('user_id',$instructor->id)->where('category','quiz')->count());
    }

    public function test_integrity_deduction_is_reviewed_reversible_and_not_cumulative(): void
    {
        [$instructor, $course] = $this->courseScenario();
        $student = $this->enrolledStudent($course);
        $quiz = $this->finalTest($course);
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $student->id, 'camera_monitoring' => true, 'integrity_policy_accepted' => true, 'started_at' => now()->subMinutes(10), 'score' => 8, 'total_points' => 10, 'percentage' => 80, 'status' => QuizAttempt::STATUS_PASSED, 'submitted_at' => now()]);
        $url = route('instructor.integrity.decide', $attempt);
        $data = ['outcome' => 'deduction', 'deduction' => 30, 'reason' => 'Confirmed unauthorized assistance after student discussion.', 'fair_review' => '1'];
        $this->actingAs($student)->post($url, $data)->assertForbidden();
        $this->actingAs($instructor)->post($url, array_diff_key($data, ['fair_review' => true]))->assertSessionHasErrors('fair_review');
        $this->assertSame(80, $attempt->fresh()->percentage);
        $this->post($url, $data)->assertRedirect();
        $this->assertSame(50, $attempt->fresh()->percentage);
        $this->post($url, $data)->assertRedirect();
        $this->assertSame(50, $attempt->fresh()->percentage);
        $this->assertSame(8, $attempt->fresh()->score);
        $this->actingAs($student)->post(route('student.integrity.respond', $attempt), ['integrity_response' => 'Please review the circumstances.'])->assertRedirect();
        $this->actingAs($instructor)->post($url, array_replace($data, ['outcome' => 'clear', 'deduction' => 0, 'reason' => 'Appeal accepted.']))->assertRedirect();
        $this->assertSame(80, $attempt->fresh()->percentage);
        $this->assertDatabaseCount('quiz_integrity_decisions', 3);
    }

    public function test_normal_lesson_quiz_still_uses_quiz_wording(): void
    {
        [, $course] = $this->courseScenario();
        $student = $this->enrolledStudent($course);
        $lesson = $course->modules()->firstOrFail()->lessons()->firstOrFail();
        $quiz = Quiz::create([
            'course_id' => $course->id,
            'lesson_id' => $lesson->id,
            'quiz_type' => Quiz::TYPE_LESSON_QUIZ,
            'title' => 'Lesson Quiz',
            'description' => 'Lesson check.',
            'passing_score' => 50,
            'max_attempts' => 2,
            'time_limit_minutes' => 10,
            'status' => Quiz::STATUS_PUBLISHED,
        ]);
        $this->singleChoiceQuestion($quiz);

        $this->actingAs($student)
            ->get(route('student.quizzes.show', $quiz))
            ->assertOk()
            ->assertSee('Timer starts only after you press Start Quiz')
            ->assertSee('Start Quiz')
            ->assertDontSee('Start Test');
    }

    public function test_student_cannot_take_unpublished_or_inaccessible_final_test(): void
    {
        [, $course] = $this->courseScenario();
        $student = $this->approvedUser(User::ROLE_STUDENT, 'blocked-final-student@example.test');
        $finalTest = $this->finalTest($course, Quiz::STATUS_DRAFT);

        $this->actingAs($student)
            ->get(route('student.quizzes.show', $finalTest))
            ->assertNotFound();

        $finalTest->update(['status' => Quiz::STATUS_PUBLISHED]);

        $this->actingAs($student)
            ->get(route('student.quizzes.show', $finalTest))
            ->assertForbidden();
    }

    public function test_final_test_result_calculates_and_certificate_template_can_show_final_score(): void
    {
        [, $course] = $this->courseScenario();
        $student = $this->enrolledStudent($course);
        $finalTest = $this->finalTest($course);
        [$correct] = $this->singleChoiceQuestion($finalTest);

        $this->actingAs($student)
            ->post(route('student.quizzes.start', $finalTest))
            ->assertRedirect();

        $attempt = QuizAttempt::query()->where('quiz_id', $finalTest->id)->where('user_id', $student->id)->firstOrFail();

        $this->actingAs($student)
            ->post(route('student.quizzes.answer', ['quiz' => $finalTest, 'attempt' => $attempt, 'questionIndex' => 0]), [
                'option_id' => $correct->id,
                'finish' => 1,
            ])
            ->assertRedirect();

        $attempt->refresh();
        $this->assertSame(1, $attempt->score);

        $this->actingAs($student)
            ->get(route('student.quizzes.show', ['quiz' => $finalTest, 'attempt' => $attempt->id]))
            ->assertOk()
            ->assertSee('Final Test result')
            ->assertSee('Retake Test');

        $this->assertStringContainsString('Final Test Score', file_get_contents(resource_path('views/certificates/pdf.blade.php')));
    }

    private function courseScenario(): array
    {
        $instructor = $this->approvedUser(User::ROLE_INSTRUCTOR, 'final-instructor-'.str()->random(8).'@example.test');
        $academy = Academy::factory()->create(['status' => Academy::STATUS_PUBLISHED]);
        $course = Course::factory()->create([
            'academy_id' => $academy->id,
            'instructor_id' => $instructor->id,
            'status' => Course::STATUS_PUBLISHED,
            'is_free' => true,
            'access_type' => Course::ACCESS_FREE,
        ]);
        $module = Module::create([
            'course_id' => $course->id,
            'title' => 'Final Module',
            'slug' => 'final-module-'.str()->random(8),
            'status' => Course::STATUS_PUBLISHED,
        ]);
        Lesson::create([
            'module_id' => $module->id,
            'title' => 'Final Lesson',
            'slug' => 'final-lesson-'.str()->random(8),
            'lesson_type' => 'text',
            'status' => Course::STATUS_PUBLISHED,
        ]);

        return [$instructor, $course];
    }

    private function finalTest(Course $course, string $status = Quiz::STATUS_PUBLISHED): Quiz
    {
        return Quiz::create([
            'course_id' => $course->id,
            'lesson_id' => null,
            'quiz_type' => Quiz::TYPE_FINAL_TEST,
            'title' => 'Final Test',
            'description' => 'Final course assessment.',
            'passing_score' => 50,
            'max_attempts' => 2,
            'time_limit_minutes' => 20,
            'status' => $status,
        ]);
    }

    private function singleChoiceQuestion(Quiz $quiz): array
    {
        $question = QuizQuestion::create([
            'quiz_id' => $quiz->id,
            'question_text' => 'What is correct?',
            'question_type' => QuizQuestion::TYPE_SINGLE_CHOICE,
            'points' => 1,
            'sort_order' => 1,
            'status' => QuizQuestion::STATUS_PUBLISHED,
        ]);
        $correct = QuizOption::create(['quiz_question_id' => $question->id, 'option_text' => 'Correct', 'is_correct' => true, 'sort_order' => 1]);
        $wrong = QuizOption::create(['quiz_question_id' => $question->id, 'option_text' => 'Wrong', 'is_correct' => false, 'sort_order' => 2]);

        return [$correct, $wrong];
    }

    private function enrolledStudent(Course $course): User
    {
        $student = $this->approvedUser(User::ROLE_STUDENT, 'final-student-'.str()->random(8).'@example.test');
        Enrollment::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => Enrollment::STATUS_ACTIVE,
            'enrolled_at' => now(),
        ]);

        return $student;
    }

    private function approvedUser(string $role, string $email): User
    {
        return User::create([
            'name' => str($role)->headline()->toString(),
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'approval_status' => User::APPROVAL_APPROVED,
            'approved_at' => now(),
        ]);
    }
}
