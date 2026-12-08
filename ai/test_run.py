import subprocess
import json
input_data = {'action': 'quiz', 'topic': 'Fractions', 'subject': 'Mathematics', 'class_name': 'Class 6', 'grade': '6', 'board': 'CBSE', 'num_questions': 15, 'lesson_plan': {'objectives': 'Students will understand fractions', 'activities': 'Practice fraction problems', 'assessment': 'Quiz on fractions', 'materials': 'Fraction worksheets'}}
result = subprocess.run(['python', 'generate.py'], input=json.dumps(input_data), capture_output=True, text=True, timeout=30)
print(result.stdout)
print('STDERR:', result.stderr)