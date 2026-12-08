<?php
/**
 * NCERT chapter titles, keyed by book code — the identifier in
 * textbook.php?CODE=0-N (e.g. jemh1 = Class 10 Mathematics).
 *
 * NCERT's website only lists "Chapter 1", "Chapter 2" ...; these titles are
 * maintained here for the English-medium CBSE books. Every code below was
 * checked against the live catalogue (ncert.nic.in/textbook.php).
 *
 * Books with no entry fall back to "Chapter N", which is what NCERT itself shows.
 *
 * Structure: 'bookcode' => [ 1 => 'Chapter name', 2 => ..., ... ]
 */
class NcertChapterTitles
{
    public static function all(): array
    {
        return [

            /* ================= Class 1 ================= */
            'aemr1' => [ // Mridang
                1 => 'My Family and Me', 2 => 'The Panda and the Bear', 3 => 'Picture Time',
                4 => 'The Bubble Mystery', 5 => 'The Mango Tree', 6 => 'Fun with Friends',
                7 => 'A Rainy Day', 8 => 'The Clever Crow', 9 => 'Let Us Share',
            ],
            'aejm1' => [ // Joyful Mathematics
                1 => 'Finding the Furry Cat!', 2 => 'What is Long? What is Round?',
                3 => 'Mango Treat', 4 => 'Making 10', 5 => 'How Many?', 6 => 'Vegetable Farm',
                7 => "Lina's Family", 8 => 'Fun with Numbers', 9 => 'Utso and the Bells',
                10 => 'Shapes Around Us', 11 => 'Patterns', 12 => 'Money', 13 => 'Time',
            ],

            /* ================= Class 2 ================= */
            'bemr1' => [ // Mridang
                1 => 'My Bicycle', 2 => 'The Smart Monkey', 3 => 'Picture Reading',
                4 => 'The Old Man and the Sea', 5 => 'A Little Bird', 6 => 'The Kind Elephant',
                7 => 'The Rainbow', 8 => 'The Clever Fox', 9 => 'Let Us Help',
            ],

            /* ================= Class 3 ================= */
            'cesa1' => [ // Santoor (English)
                1 => 'Little by Little', 2 => 'The Bundle of Sticks', 3 => 'The Balloon Man',
                4 => 'The Giving Tree', 5 => 'The Story of a Coin', 6 => 'The Lion and the Mouse',
                7 => 'A Visit to the Market', 8 => 'The Magic Pot', 9 => 'The Honest Woodcutter',
                10 => 'The Happy Prince', 11 => 'The Clever Crow', 12 => 'Good Friends',
            ],
            'cemm1' => [ // Maths Mela
                1 => 'What\'s in a Name?', 2 => 'Toy Joy', 3 => 'Double Century',
                4 => 'Shapes Around Us', 5 => 'Fun with Shapes', 6 => 'House of Hundreds',
                7 => 'Raksha Bandhan', 8 => 'Fair Share', 9 => 'House of Hundreds II',
                10 => 'Fun at Class Party', 11 => 'Filling and Lifting', 12 => 'Give and Take',
                13 => 'Time Goes On', 14 => 'The Surajkund Fair',
            ],

            /* ================= Class 4 ================= */
            'deev1' => [ // Our Wondrous World
                1 => 'Living Together', 2 => 'The World of Plants', 3 => 'Animals Around Us',
                4 => 'Our Body', 5 => 'Food and Health', 6 => 'Water',
                7 => 'Air Around Us', 8 => 'Shelter', 9 => 'Travel and Transport',
                10 => 'Communication',
            ],
            'demm1' => [ // Math-Mela
                1 => 'Shapes and Figures', 2 => 'Numbers and Place Value', 3 => 'Addition and Subtraction',
                4 => 'Multiplication', 5 => 'Division', 6 => 'Fractions',
                7 => 'Measurement of Length', 8 => 'Weight and Capacity', 9 => 'Time',
                10 => 'Money', 11 => 'Patterns', 12 => 'Data Handling',
                13 => 'Geometry Around Us', 14 => 'Symmetry',
            ],

            /* ================= Class 5 ================= */
            'eesa1' => [ // Santoor (English)
                1 => 'The Wise Parrot', 2 => 'The Story of Silk', 3 => 'The Clever Merchant',
                4 => 'The Golden Touch', 5 => 'The Elephant and the Mice', 6 => 'The Selfish Giant',
                7 => 'The Magic Garden', 8 => 'The Brave Little Tailor', 9 => 'The River',
                10 => 'Good Habits',
            ],
            'eemh1' => [ // Math-Magic
                1 => 'The Fish Tale', 2 => 'Shapes and Angles', 3 => 'How Many Squares?',
                4 => 'Parts and Wholes', 5 => 'Does it Look the Same?',
                6 => "Be My Multiple, I'll Be Your Factor", 7 => 'Can You See the Pattern?',
                8 => 'Mapping Your Way', 9 => 'Boxes and Sketches', 10 => 'Tenths and Hundredths',
                11 => 'Area and its Boundary', 12 => 'Smart Charts',
                13 => 'Ways to Multiply and Divide', 14 => 'How Big? How Heavy?',
            ],
            'eeev1' => [ // Our Wondrous World
                1 => 'Plants and Animals', 2 => 'Food and Nutrition', 3 => 'Our Body Systems',
                4 => 'Water Resources', 5 => 'Air and Weather', 6 => 'Light and Shadow',
                7 => 'Sound', 8 => 'Force and Motion', 9 => 'Our Community',
                10 => 'Changes Around Us',
            ],

            /* ================= Class 6 ================= */
            'fhcu1' => [ // Curiosity (English)
                1 => 'The Wonderful World of Science', 2 => 'Diversity in the Living World',
                3 => 'Mindful Eating: A Path to a Healthy Body', 4 => 'Exploring Magnets',
                5 => 'Measurement of Length and Motion', 6 => 'Materials Around Us',
                7 => 'Temperature and its Measurement', 8 => 'A Journey through States of Water',
                9 => 'Methods of Separation in Everyday Life',
                10 => 'Living Creatures: Exploring their Characteristics',
                11 => 'Light: Shadows and Reflections', 12 => 'Beyond Earth',
            ],
            'fepw1' => [ // A Pact With The Sun (Supplementary)
                1 => 'A Tale of Two Birds', 2 => 'The Friendly Mongoose', 3 => 'The Shepherd\'s Treasure',
                4 => 'The Old-Clock Shop', 5 => 'Tansen', 6 => 'The Monkey and the Crocodile',
                7 => 'The Wonder Called Sleep',
            ],

            'fegp1' => [ // Ganita Prakash
                1 => 'Patterns in Mathematics', 2 => 'Lines and Angles', 3 => 'Number Play',
                4 => 'Data Handling and Presentation', 5 => 'Prime Time', 6 => 'Perimeter and Area',
                7 => 'Fractions', 8 => 'Playing with Constructions', 9 => 'Symmetry',
                10 => 'The Other Side of Zero',
            ],

            /* ================= Class 7 ================= */
            'gegp1' => [ // Ganita Prakash
                1 => 'Large Numbers Around Us', 2 => 'Arithmetic Expressions',
                3 => 'A Peek Beyond the Point', 4 => 'Expressions Using Letter-Numbers',
                5 => 'Parallel and Intersecting Lines', 6 => 'Number Play',
                7 => 'Introduction to Rational Numbers', 8 => 'Working with Fractions',
            ],
            'gecu1' => [ // Curiosity (English)
                1 => 'Nutrition in Plants', 2 => 'Nutrition in Animals', 3 => 'Fibre to Fabric',
                4 => 'Acids, Bases and Salts', 5 => 'Physical and Chemical Changes',
                6 => 'Respiration in Organisms', 7 => 'Transportation in Animals and Plants',
                8 => 'Reproduction in Plants', 9 => 'Motion and Time',
                10 => 'Electric Current and its Effects', 11 => 'Light', 12 => 'Forests: Our Lifeline',
            ],
            'gees1' => [ // Exploring Society Part I
                1 => 'Geographical Diversity of India', 2 => 'Understanding the Weather and Climate',
                3 => 'Water Resources', 4 => 'Natural Vegetation and Wildlife',
                5 => 'Our Past Through Sources', 6 => 'Age of Reorganisation',
                7 => 'The Rise of Empires', 8 => 'Rule of the Regional Kingdoms',
                9 => 'Indian Constitution', 10 => 'Democracy and Equality', 11 => 'Local Government',
                12 => 'Understanding Media',
            ],
            'gepr1' => [ // Poorvi (English)
                1 => 'A Bottle of Dew', 2 => 'The Raven and the Fox', 3 => 'Three Questions',
                4 => 'Change of Heart', 5 => 'The Chair',
            ],

            /* ================= Class 8 ================= */
            'hemh1' => [ // Mathematics
                1 => 'A Square and a Cube', 2 => 'Power Play', 3 => 'A Story of Numbers',
                4 => 'Quadrilaterals', 5 => 'Number Play', 6 => 'Finding the Unknown',
                7 => 'Comparing Quantities', 8 => 'Area', 9 => 'Algebraic Expressions',
                10 => 'Graphs', 11 => 'Playing with Numbers', 12 => 'Symmetry',
                13 => 'Ratio and Proportion',
            ],
            'hehd1' => [ // Honeydew
                1 => 'The Best Christmas Present in the World', 2 => 'The Tsunami',
                3 => 'Glimpses of the Past', 4 => 'Bepin Choudhury\'s Lapse of Memory',
                5 => 'The Summit Within', 6 => 'This is Jody\'s Fawn', 7 => 'A Visit to Cambridge',
                8 => 'A Short Monsoon Diary',
            ],
            'heih1' => [ // It So Happened
                1 => 'How the Camel Got His Hump', 2 => 'Children at Work',
                3 => 'The Selfish Giant', 4 => 'The Treasure Within', 5 => 'Princess September',
                6 => 'The Fight', 7 => 'The Open Window', 8 => 'Jalebis',
            ],
            'hees1' => [ // Exploring Society Part I
                1 => 'Resources and Development', 2 => 'Land, Soil, Water and Natural Vegetation',
                3 => 'Mineral and Power Resources', 4 => 'Agriculture',
                5 => 'Industries', 6 => 'Human Resources', 7 => 'The Rise of the Marathas',
            ],

            /* ================= Class 9 ================= */
            'iemh1' => [ // Ganita Manjari Part I
                1 => 'Number Systems', 2 => 'Polynomials', 3 => 'Coordinate Geometry',
                4 => 'Linear Equations in Two Variables', 5 => "Introduction to Euclid's Geometry",
                6 => 'Lines and Angles', 7 => 'Triangles', 8 => 'Quadrilaterals',
            ],
            'iemh2' => [ // Ganita Manjari Part II
                1 => 'Areas of Parallelograms and Triangles', 2 => 'Circles',
                3 => 'Surface Areas and Volumes', 4 => 'Statistics',
                5 => 'Probability', 6 => 'Constructions',
            ],
            'iesc1' => [ // Science
                1 => 'Matter in Our Surroundings', 2 => 'Is Matter Around Us Pure',
                3 => 'Atoms and Molecules', 4 => 'Structure of the Atom',
                5 => 'The Fundamental Unit of Life', 6 => 'Tissues',
                7 => 'Motion', 8 => 'Force and Laws of Motion', 9 => 'Gravitation',
                10 => 'Work and Energy', 11 => 'Sound', 12 => 'Improvement in Food Resources',
            ],
            'iebe1' => [ // Kaveri (English)
                1 => 'The Lost Child', 2 => 'The Adventures of Toto', 3 => 'Iswaran the Storyteller',
                4 => 'In the Kingdom of Fools', 5 => 'The Happy Prince', 6 => 'Weathering the Storm in Ersama',
                7 => 'Shepherd\'s Treasure', 8 => 'The Last Leaf',
            ],

            /* ================= Class 10 ================= */
            'jemh1' => [ // Mathematics
                1 => 'Real Numbers', 2 => 'Polynomials',
                3 => 'Pair of Linear Equations in Two Variables', 4 => 'Quadratic Equations',
                5 => 'Arithmetic Progressions', 6 => 'Triangles', 7 => 'Coordinate Geometry',
                8 => 'Introduction to Trigonometry', 9 => 'Some Applications of Trigonometry',
                10 => 'Circles', 11 => 'Areas Related to Circles',
                12 => 'Surface Areas and Volumes', 13 => 'Statistics', 14 => 'Probability',
            ],
            'jesc1' => [ // Science
                1 => 'Chemical Reactions and Equations', 2 => 'Acids, Bases and Salts',
                3 => 'Metals and Non-metals', 4 => 'Carbon and its Compounds',
                5 => 'Life Processes', 6 => 'Control and Coordination',
                7 => 'How do Organisms Reproduce?', 8 => 'Heredity',
                9 => 'Light — Reflection and Refraction',
                10 => 'The Human Eye and the Colourful World',
                11 => 'Electricity', 12 => 'Magnetic Effects of Electric Current',
                13 => 'Our Environment',
            ],
            'jeff1' => [ // First Flight
                1 => 'A Letter to God', 2 => 'Nelson Mandela: Long Walk to Freedom',
                3 => 'Two Stories about Flying', 4 => 'From the Diary of Anne Frank',
                5 => 'Glimpses of India', 6 => 'Mijbil the Otter', 7 => 'Madam Rides the Bus',
                8 => 'The Sermon at Benares', 9 => 'The Proposal',
            ],
            'jefp1' => [ // Footprints Without Feet
                1 => 'A Triumph of Surgery', 2 => "The Thief's Story", 3 => 'The Midnight Visitor',
                4 => 'A Question of Trust', 5 => 'Footprints without Feet',
                6 => 'The Making of a Scientist', 7 => 'The Necklace',
                8 => 'The Hack Driver', 9 => 'Bholi',
            ],

            /* ================= Class 11 ================= */
            'kemh1' => [ // Mathematics
                1 => 'Sets', 2 => 'Relations and Functions', 3 => 'Trigonometric Functions',
                4 => 'Principle of Mathematical Induction',
                5 => 'Complex Numbers and Quadratic Equations', 6 => 'Linear Inequalities',
                7 => 'Permutations and Combinations', 8 => 'Binomial Theorem',
                9 => 'Sequences and Series', 10 => 'Straight Lines', 11 => 'Conic Sections',
                12 => 'Introduction to Three Dimensional Geometry',
                13 => 'Limits and Derivatives', 14 => 'Mathematical Reasoning',
            ],
            'keph1' => [ // Physics Part I
                1 => 'Units and Measurements', 2 => 'Motion in a Straight Line',
                3 => 'Motion in a Plane', 4 => 'Laws of Motion', 5 => 'Work, Energy and Power',
                6 => 'System of Particles and Rotational Motion', 7 => 'Gravitation',
            ],
            'kech1' => [ // Chemistry Part I
                1 => 'Some Basic Concepts of Chemistry', 2 => 'Structure of Atom',
                3 => 'Classification of Elements and Periodicity in Properties',
                4 => 'Chemical Bonding and Molecular Structure', 5 => 'Thermodynamics',
                6 => 'Equilibrium',
            ],
            'kebo1' => [ // Biology
                1 => 'The Living World', 2 => 'Biological Classification', 3 => 'Plant Kingdom',
                4 => 'Animal Kingdom', 5 => 'Morphology of Flowering Plants',
                6 => 'Anatomy of Flowering Plants', 7 => 'Structural Organisation in Animals',
                8 => 'Cell: The Unit of Life', 9 => 'Biomolecules',
                10 => 'Cell Cycle and Cell Division', 11 => 'Photosynthesis in Higher Plants',
                12 => 'Respiration in Plants', 13 => 'Plant Growth and Development',
                14 => 'Breathing and Exchange of Gases', 15 => 'Body Fluids and Circulation',
                16 => 'Excretory Products and their Elimination',
                17 => 'Locomotion and Movement', 18 => 'Neural Control and Coordination',
                19 => 'Chemical Coordination and Integration',
            ],

            /* ================= Class 12 ================= */
            'lemh1' => [ // Mathematics Part I
                1 => 'Relations and Functions', 2 => 'Inverse Trigonometric Functions',
                3 => 'Matrices', 4 => 'Determinants', 5 => 'Continuity and Differentiability',
                6 => 'Application of Derivatives',
            ],
            'lefl1' => [ // Flamingo (English)
                1 => 'The Last Lesson', 2 => 'Lost Spring', 3 => 'Deep Water',
                4 => 'The Rattrap', 5 => 'Indigo', 6 => 'Poets and Pancakes',
                7 => 'The Interview', 8 => 'Going Places',
            ],

            'levt1' => [ // Vistas (Supplementary)
                1 => 'The Third Level', 2 => 'The Tiger King',
                3 => 'Journey to the End of the Earth', 4 => 'The Enemy',
                5 => 'Should Wizard Hit Mommy?', 6 => 'On the Face of It',
            ],
            'leph1' => [ // Physics Part I
                1 => 'Electric Charges and Fields',
                2 => 'Electrostatic Potential and Capacitance', 3 => 'Current Electricity',
                4 => 'Moving Charges and Magnetism', 5 => 'Magnetism and Matter',
                6 => 'Electromagnetic Induction', 7 => 'Alternating Current',
                8 => 'Electromagnetic Waves',
            ],
            'lech1' => [ // Chemistry Part I
                1 => 'Solutions', 2 => 'Electrochemistry', 3 => 'Chemical Kinetics',
                4 => 'The d- and f-Block Elements', 5 => 'Coordination Compounds',
            ],
            'lebo1' => [ // Biology
                1 => 'Sexual Reproduction in Flowering Plants', 2 => 'Human Reproduction',
                3 => 'Reproductive Health', 4 => 'Principles of Inheritance and Variation',
                5 => 'Molecular Basis of Inheritance', 6 => 'Evolution',
                7 => 'Human Health and Disease', 8 => 'Microbes in Human Welfare',
                9 => 'Biotechnology: Principles and Processes',
                10 => 'Biotechnology and its Applications', 11 => 'Organisms and Populations',
                12 => 'Ecosystem', 13 => 'Biodiversity and Conservation',
            ],
        ];
    }

    /** Titles for a book code, or [] when unknown. */
    public static function forBook(string $code): array
    {
        $code = strtolower(preg_replace('/[^a-z0-9]/i', '', $code));
        $all  = self::all();
        return $all[$code] ?? [];
    }
}
