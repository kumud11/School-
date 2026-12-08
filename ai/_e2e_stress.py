import json, sys, time
sys.path.insert(0, '.')
from generate import generate_quiz, detect_category, generate_lesson_plan_questions, generate_fallback_questions

def validate(questions, label):
    problems = []
    if not questions:
        problems.append('no questions returned')
    seen_q = set()
    for i, q in enumerate(questions):
        qt = (q.get('question') or '').strip().lower()
        if not qt: problems.append(f'Q{i}: empty question')
        if qt in seen_q: problems.append(f'Q{i}: duplicate question')
        seen_q.add(qt)
        opts = q.get('options') or []
        if len(opts) != 4: problems.append(f'Q{i}: {len(opts)} options (need 4)')
        low = [str(o).strip().lower() for o in opts]
        if len(set(low)) != len(low): problems.append(f'Q{i}: duplicate options')
        ci = q.get('correct_index')
        if not isinstance(ci, int) or ci < 0 or ci > 3: problems.append(f'Q{i}: bad correct_index {ci}')
    status = 'OK' if not problems else 'PROBLEMS'
    print(f"[{label}] {len(questions)} questions -> {status}")
    for p in problems[:10]: print("   !", p)
    return not problems

allok = True

# 1. Stress: 60 questions from a SMALL lesson plan (forces all fallback paths)
print("=== Stress test: 60 questions, minimal lesson plan ===")
cat = detect_category('Mathematics', 'Fractions')
lp = {'objectives': 'Students will understand fractions', 'activities': 'Practice fraction problems'}
t0 = time.time()
q = generate_lesson_plan_questions(lp, 'Fractions', 'Mathematics', 'Class 6', 60)
el = time.time() - t0
print(f"lesson-plan generator returned {len(q)} questions in {el:.2f}s (terminated)")
allok &= validate(q, 'lesson-plan x60')

# 2. Direct fallback bank for every category at high count
print("\n=== Fallback bank stress: 50 per category ===")
for category in ['math','science','english','social','general']:
    t0 = time.time()
    q = generate_fallback_questions('Fractions', 'Mathematics', 'Class 6', category, 50)
    el = time.time() - t0
    ok = validate(q, f'fallback {category} x50 ({el:.2f}s)')
    allok &= ok

# 3. Full generate_quiz pipeline (what the API calls), several sizes
print("\n=== Full generate_quiz pipeline ===")
for n in [1, 5, 10, 25, 50]:
    t0 = time.time()
    quiz = generate_quiz('Fractions','Mathematics','Class 6','6','CBSE', detect_category('Mathematics','Fractions'), n, {'objectives':'x','activities':'y','assessment':'z','materials':'w'})
    el = time.time() - t0
    qs = quiz.get('questions', [])
    ok = validate(qs, f'generate_quiz n={n} ({el:.2f}s)')
    allok &= ok

print("\n=== OVERALL:", "ALL PASS" if allok else "FAILURES PRESENT", "===")
sys.exit(0 if allok else 1)
