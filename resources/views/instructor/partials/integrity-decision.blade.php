@if ($attempt->integrity_policy_accepted)
<div class="mt-5 rounded-xl border border-slate-200 bg-white p-5">
    <h3 class="font-bold text-mk-navy">Integrity decision</h3>
    <p class="mt-2 text-sm text-slate-600">Camera observations alone do not establish misconduct. Apply only the institution's published policy. Speak to the student first and consider accommodations and technical faults. A new decision replaces the previous deduction, rather than adding to it.</p>
    <p class="mt-3 whitespace-pre-wrap text-sm"><strong>Student explanation / appeal:</strong> {{ $attempt->integrity_response ?: 'None submitted. Offer the student a chance to respond before imposing a penalty.' }}</p>
    <p class="mt-2 text-sm font-semibold">Current deduction: {{ $attempt->integrity_deduction }} percentage points</p>
    @foreach (\Illuminate\Support\Facades\DB::table('quiz_integrity_decisions')->where('quiz_attempt_id', $attempt->id)->orderBy('id')->get() as $decision)
        <p class="mt-2 text-sm">{{ $decision->created_at }} · {{ ucfirst($decision->outcome) }} · {{ $decision->deduction }} percentage points — {{ $decision->reason }}</p>
    @endforeach
    <form method="POST" action="{{ route('instructor.integrity.decide', $attempt) }}" class="mt-4 space-y-3">
        @csrf
        <label class="block text-sm font-semibold">Outcome
            <select name="outcome" required class="mt-1 block rounded-lg border-slate-200">
                <option value="clear">Clear / withdraw penalty</option><option value="warning">Formal warning</option><option value="deduction">Percentage-point deduction</option>
            </select>
        </label>
        <label class="block text-sm font-semibold">Deduction (0–100 percentage points)
            <input type="number" name="deduction" min="0" max="100" value="0" required class="mt-1 block rounded-lg border-slate-200">
        </label>
        <label class="block text-sm font-semibold">Written reason and supporting evidence (visible to the student)
            <textarea name="reason" maxlength="2000" required rows="3" class="mt-1 block w-full rounded-lg border-slate-200"></textarea>
        </label>
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="fair_review" value="1" required> I reviewed the evidence, offered the student a chance to respond and considered mitigation. This decision follows our published policy.</label>
        <x-button type="submit" size="sm">Save integrity decision</x-button>
    </form>
</div>

@else
<p class="mt-3 text-sm">This attempt started under the earlier no-penalty policy. New penalty decisions apply only to attempts started under the updated policy.</p>
@endif
