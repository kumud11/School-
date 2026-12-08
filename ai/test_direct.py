import sys
sys.path.insert(0, '.')

# Import the module functions
from generate import generate_quiz_plan

input_data = {'action': 'quiz', 'topic': 'Fractions', 'subject': 'Mathematics', 'class_name': 'Class 6', 'grade': '6', 'board': 'CBSE', 'num_questions': 15, 'lesson_plan': {'objectives': 'Students will understand fractions', 'activities': 'Practice fraction problems', 'assessment': 'Quiz on fractions', 'materials': 'Fraction worksheets'}}
result = generate_quiz_plan(input_data)
import json
print(json.dumps(result, indent=2))