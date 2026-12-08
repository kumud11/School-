import sys
sys.path.insert(0, '.')

# Import just the functions we need to test
from generate import generate_quiz, detect_category

# Test with a simple quiz generation
topic = 'Fractions'
subject = 'Mathematics'
class_name = 'Class 6'
grade = '6'
board = 'CBSE'
category = detect_category(subject, topic)
num_questions = 15
lesson_plan = {'objectives': 'Students will understand fractions', 'activities': 'Practice fraction problems', 'assessment': 'Quiz on fractions', 'materials': 'Fraction worksheets'}

quiz = generate_quiz(topic, subject, class_name, grade, board, category, num_questions, lesson_plan)
import json
print(json.dumps(quiz, indent=2))