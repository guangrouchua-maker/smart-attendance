<?php

namespace Database\Seeders;

use App\Models\ClassGroup;
use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class MainSystemSeeder extends Seeder
{
    private const MAX_LECTURE_GROUP = 120;
    private const MAX_SMALL_GROUP = 30;

    public function run(): void
    {
        $lecturers = $this->createLecturers();

        // ---- Students: two cohorts ----
        $year3 = $this->createStudents(110, 'S2024', 'student1@demo.test', 'Student One');
        $year2 = $this->createStudents(90, 'S2025', 'student2@demo.test', 'Student Two');

        // ---- Courses ----
        $courses = [
            ['CSC3104', 'Web Application Development',   'practical', 0,  [1, 2],        [$year3]],
            ['CSC3205', 'Database Systems',              'practical', 0,  [4, 7, 9, 1],  [$year3, $year2]],
            ['CSC3301', 'Information Security',          'practical', 3,  [4, 5],        [$year3]],
            ['CSC3402', 'Software Engineering',          'tutorial',  6,  [7, 1],        [$year3]],
            ['CSC3500', 'Artificial Intelligence',       'practical', 8,  [9, 2],        [$year3]],
            ['MPU3113', 'Ethics and Civilisation',       'tutorial',  10, [11, 12, 13],  [$year3, $year2]],
            ['CSC2101', 'Data Structures and Algorithms','practical', 12, [13, 5],       [$year2]],
            ['CSC2203', 'Operating Systems',             'practical', 11, [2, 4],        [$year2]],
            ['CSC2304', 'Computer Networks',             'practical', 9,  [3, 6],        [$year2]],
            ['CSC2405', 'Discrete Mathematics',          'tutorial',  13, [10, 11],      [$year2]],
        ];

        foreach ($courses as [$code, $name, $smallType, $lectureBy, $tutors, $cohorts]) {
            $course = Course::create(['code' => $code, 'name' => $name]);
            $students = collect($cohorts)->flatten(1);

            // Lecture groups (L1, L2, ...), max 120 each
            $this->createGroups($course, 'lecture', 'L', $students, self::MAX_LECTURE_GROUP,
                fn () => $lecturers[$lectureBy]);

            // Practical (P1, P2...) or tutorial (T1, T2...) groups, max 30 each
            $turn = 0;
            $this->createGroups($course, $smallType, $smallType === 'practical' ? 'P' : 'T',
                $students->shuffle(), self::MAX_SMALL_GROUP,
                function () use ($lecturers, $tutors, &$turn) {
                    return $lecturers[$tutors[$turn++ % count($tutors)]];
                });
        }
    }

    /** Split students evenly into the fewest groups that respect the size limit. */
    private function createGroups(Course $course, string $type, string $prefix, Collection $students, int $max, callable $pickLecturer): void
    {
        $groupCount = (int) ceil($students->count() / $max);
        $chunks = $students->split($groupCount);

        foreach ($chunks as $i => $members) {
            $group = ClassGroup::create([
                'course_id' => $course->id,
                'type' => $type,
                'group_code' => $prefix . ($i + 1),
                'lecturer_id' => $pickLecturer()->id,
            ]);

            $group->students()->attach($members->pluck('id'));
        }
    }

    /**
     * @return User[]
     */
    private function createLecturers(): array
    {
        $names = [
            'Dr. Aisyah Rahman', 'Mr. Daniel Tan', 'Ms. Priya Nair', 'Dr. Lim Wei Jie',
            'Mr. Hafiz Ismail', 'Ms. Chong Mei Ling', 'Dr. Suresh Kumar', 'Ms. Nurul Huda',
            'Dr. Wong Kah Hoe', 'Mr. Farid Zainal', 'Dr. Siti Aminah', 'Mr. Kevin Lau',
            'Dr. Ravi Chandran', 'Ms. Tan Hui Min',
        ];

        $lecturers = [];
        foreach ($names as $i => $name) {
            $number = $i + 1;
            $lecturers[] = User::factory()->lecturer()->create([
                'name' => $name,
                'id_number' => sprintf('L1%04d', $number),
                'email' => "lecturer{$number}@demo.test",
                'department' => 'School of Computer Science',
                'position' => str_starts_with($name, 'Dr.') ? 'Senior Lecturer' : 'Lecturer',
            ]);
        }

        return $lecturers;
    }

    /** Create a cohort of students; the first one gets a fixed demo login. */
    private function createStudents(int $count, string $idPrefix, string $demoEmail, string $demoName): Collection
    {
        return collect(range(1, $count))->map(function (int $n) use ($idPrefix, $demoEmail, $demoName) {
            $overrides = [
                'id_number' => sprintf('%s%04d', $idPrefix, $n),
                'programme' => 'Bachelor of Computer Science (Hons) · ' . ($idPrefix === 'S2024' ? 'Year 3' : 'Year 2'),
            ];

            if ($n === 1) {
                $overrides += ['name' => $demoName, 'email' => $demoEmail];
            }

            return User::factory()->create($overrides);
        });
    }
}
