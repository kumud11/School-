from generate import generate_lesson_plan_questions
lp = {'objectives': 'Students will understand fractions', 'activities': 'Practice fraction problems', 'assessment': 'Quiz on fractions', 'materials': 'Fraction worksheets'}
questions = generate_lesson_plan_questions(lp, 'Fractions', 'Mathematics', 'Class 6', 15)
print('Number of questions:', len(questions))
for q in questions:
    print('Q' + str(q["number"]) + ': ' + q["question"])
    print('  Options:', q["options"])
    print('  Correct:', q["correct_index"])