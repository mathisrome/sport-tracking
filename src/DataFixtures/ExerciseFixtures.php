<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Exercise;
use App\Enum\Muscle;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Global exercise library, taken from the coach's Excel programs (PROG 1 to PROG 3): English name,
 * slot muscle and video as in the sheet, plus a French name.
 */
final class ExerciseFixtures extends Fixture
{
    /** @var list<array{en: string, fr: string, muscle: Muscle, secondary?: list<Muscle>, video?: string}> */
    private const array EXERCISES = [
        ['en' => '45° Hip Extension', 'fr' => 'Extension de hanche à 45°', 'muscle' => Muscle::Hamstrings, 'secondary' => [Muscle::Glutes], 'video' => 'https://www.youtube.com/watch?v=T2hbo9TPoDc&list=PLBGM9JaTEmzcZdB6b5T3DS3ANZbXifJZE'],
        ['en' => '45° Spinal Extension', 'fr' => 'Extension lombaire à 45°', 'muscle' => Muscle::Spinal, 'video' => 'https://www.youtube.com/watch?v=0PgpeDSS2BQ&list=PLBGM9JaTEmzeVxzBdioKO5Yq2ZYTz5abU&index=29'],
        ['en' => 'Abductors Machine', 'fr' => 'Abducteurs à la machine', 'muscle' => Muscle::Glutes, 'video' => 'https://www.youtube.com/watch?v=3PuAryHtrjI&list=PLBGM9JaTEmzf5zouirR9C_woHdapqYJgm&index=3'],
        ['en' => 'ABMAT Crunch', 'fr' => 'Crunch sur AbMat', 'muscle' => Muscle::Abs, 'video' => 'https://www.youtube.com/watch?v=c26qTy_170g&list=PLBGM9JaTEmzc0YPs_MM52e79oqq6-Al4V&index=2'],
        ['en' => 'Banded BB EZ Curl', 'fr' => 'Curl barre EZ avec élastique', 'muscle' => Muscle::Biceps, 'video' => 'https://www.youtube.com/watch?v=DuaJtHVzJmw&list=PLBGM9JaTEmzeCbimO89v4RrUYGNELZNAC&index=3'],
        ['en' => 'BB Ez Curl', 'fr' => 'Curl barre EZ', 'muscle' => Muscle::Biceps, 'video' => 'https://www.youtube.com/watch?v=XOIG-pDKiag&list=PLBGM9JaTEmzeCbimO89v4RrUYGNELZNAC&index=11'],
        ['en' => 'BB Ez Skullcrusher', 'fr' => 'Barre au front EZ', 'muscle' => Muscle::Triceps, 'video' => 'https://www.youtube.com/watch?v=2pfPnGFWX4c&list=PLBGM9JaTEmzetlP9pHcm-beyKZzsMd5ze'],
        ['en' => 'Bench Press', 'fr' => 'Développé couché', 'muscle' => Muscle::Chest, 'secondary' => [Muscle::Shoulders, Muscle::Triceps], 'video' => 'https://www.youtube.com/watch?v=F2FSKOAcgFU&list=PLBGM9JaTEmzeafmCYBWDdMzWGFTvsyXtA'],
        ['en' => 'Cable Crunch', 'fr' => 'Crunch à la poulie', 'muscle' => Muscle::Abs, 'video' => 'https://www.youtube.com/watch?v=NsxGjnRpZdM&list=PLBGM9JaTEmzc0YPs_MM52e79oqq6-Al4V&index=4'],
        ['en' => 'Cable Lat Pull Around', 'fr' => 'Tirage unilatéral croisé à la poulie', 'muscle' => Muscle::Back, 'video' => 'https://www.youtube.com/watch?v=JhVpfxq-Syw&list=PLBGM9JaTEmzeVxzBdioKO5Yq2ZYTz5abU&index=6'],
        ['en' => 'Chest supported Lateral Raise', 'fr' => 'Élévations latérales buste appuyé', 'muscle' => Muscle::Shoulders, 'video' => 'https://www.youtube.com/watch?v=t2H723qGdMY&list=PLBGM9JaTEmzdu-38N1dncOZqZC7eCVV6u&index=5'],
        ['en' => 'Close Grip Cable Row', 'fr' => 'Tirage horizontal à la poulie prise serrée', 'muscle' => Muscle::Back, 'video' => 'https://www.youtube.com/watch?v=S_5qQHrgPrY&list=PLBGM9JaTEmzeVxzBdioKO5Yq2ZYTz5abU&index=14'],
        ['en' => 'Cross Over Cable Triceps Extension', 'fr' => 'Extension triceps croisée à la poulie', 'muscle' => Muscle::Triceps, 'video' => 'https://www.youtube.com/watch?v=-pbV2EpObJM&list=PLBGM9JaTEmzetlP9pHcm-beyKZzsMd5ze'],
        ['en' => 'D Handle Lat Pull Down', 'fr' => 'Tirage vertical poignée en D', 'muscle' => Muscle::Back, 'video' => 'https://www.youtube.com/watch?v=7KrY3qhgzmo&list=PLBGM9JaTEmzeVxzBdioKO5Yq2ZYTz5abU&index=11'],
        ['en' => 'DB Lateral Raise', 'fr' => 'Élévations latérales haltères', 'muscle' => Muscle::Shoulders, 'video' => 'https://www.youtube.com/watch?v=-qR5xBYpkOo&list=PLBGM9JaTEmzdu-38N1dncOZqZC7eCVV6u&index=6'],
        ['en' => 'Hammer Cable Curl', 'fr' => 'Curl marteau à la poulie', 'muscle' => Muscle::Biceps, 'video' => 'https://www.youtube.com/watch?v=M9a3O3nlMCw&list=PLBGM9JaTEmzeCbimO89v4RrUYGNELZNAC&index=5'],
        ['en' => 'Hammer DB Curl', 'fr' => 'Curl marteau haltères', 'muscle' => Muscle::Biceps, 'video' => 'https://www.youtube.com/watch?v=eb25M28Y6Ck&list=PLBGM9JaTEmzeCbimO89v4RrUYGNELZNAC&index=9'],
        ['en' => 'High Incline DB Press', 'fr' => 'Développé incliné haut haltères', 'muscle' => Muscle::Shoulders, 'secondary' => [Muscle::Chest, Muscle::Triceps], 'video' => 'https://www.youtube.com/watch?v=Px14pe9XLO4&list=PLBGM9JaTEmzdu-38N1dncOZqZC7eCVV6u&index=4'],
        ['en' => 'High Incline Smith Press', 'fr' => 'Développé incliné haut à la Smith', 'muscle' => Muscle::Shoulders, 'secondary' => [Muscle::Chest, Muscle::Triceps], 'video' => 'https://www.youtube.com/watch?v=adp8sWCaieA&list=PLBGM9JaTEmzdu-38N1dncOZqZC7eCVV6u&index=15'],
        ['en' => 'Horizontal Leg Press', 'fr' => 'Presse à cuisses horizontale', 'muscle' => Muscle::Quadriceps, 'secondary' => [Muscle::Glutes], 'video' => 'https://www.youtube.com/watch?v=qv9Zg16R3lQ&list=PLBGM9JaTEmzfFhJnT1941aVg7llsNH2AE&index=5'],
        ['en' => 'Incline BB Ez Skullcrusher', 'fr' => 'Barre au front EZ sur banc incliné', 'muscle' => Muscle::Triceps, 'video' => 'https://www.youtube.com/watch?v=nzCBM9OZZ4M&list=PLBGM9JaTEmzetlP9pHcm-beyKZzsMd5ze&index=7'],
        ['en' => 'Incline DB Curl', 'fr' => 'Curl incliné haltères', 'muscle' => Muscle::Biceps, 'video' => 'https://www.youtube.com/watch?v=Ark-WgZ2cNQ&list=PLBGM9JaTEmzeCbimO89v4RrUYGNELZNAC&index=2'],
        ['en' => 'KB Chest Supported Row', 'fr' => 'Rowing kettlebell buste appuyé', 'muscle' => Muscle::Traps, 'secondary' => [Muscle::Back], 'video' => 'https://www.youtube.com/watch?v=9z2IiqvsdTg&list=PLBGM9JaTEmzeVxzBdioKO5Yq2ZYTz5abU&index=24'],
        ['en' => 'Leg Extension', 'fr' => 'Leg extension', 'muscle' => Muscle::Quadriceps, 'video' => 'https://www.youtube.com/watch?v=6jtvWlW-Mys&list=PLBGM9JaTEmzfFhJnT1941aVg7llsNH2AE'],
        ['en' => 'Low Incline DB Press', 'fr' => 'Développé incliné bas haltères', 'muscle' => Muscle::Chest, 'secondary' => [Muscle::Shoulders, Muscle::Triceps], 'video' => 'https://www.youtube.com/watch?v=fLWymE1Kcfc&list=PLBGM9JaTEmzeafmCYBWDdMzWGFTvsyXtA&index=8'],
        ['en' => 'Low Incline Smith Press', 'fr' => 'Développé incliné bas à la Smith', 'muscle' => Muscle::Chest, 'secondary' => [Muscle::Shoulders, Muscle::Triceps], 'video' => 'https://www.youtube.com/watch?v=ycQUlFj-KjI&list=PLBGM9JaTEmzeafmCYBWDdMzWGFTvsyXtA&index=2'],
        ['en' => 'Lying Leg Curl', 'fr' => 'Leg curl allongé', 'muscle' => Muscle::Hamstrings, 'video' => 'https://www.youtube.com/watch?v=3LDbm2noOhw&list=PLBGM9JaTEmzcZdB6b5T3DS3ANZbXifJZE&index=2'],
        ['en' => 'Machine Belt Squat', 'fr' => 'Belt squat à la machine', 'muscle' => Muscle::Quadriceps, 'secondary' => [Muscle::Glutes]],
        ['en' => 'Machine Chest Press', 'fr' => 'Développé couché à la machine', 'muscle' => Muscle::Chest, 'secondary' => [Muscle::Triceps], 'video' => 'https://www.youtube.com/watch?v=-slSF18Jetg&list=PLBGM9JaTEmzeafmCYBWDdMzWGFTvsyXtA&index=4'],
        ['en' => 'Machine Fly', 'fr' => 'Écarté à la machine', 'muscle' => Muscle::Chest, 'video' => 'https://www.youtube.com/watch?v=ed91as5vifI&list=PLBGM9JaTEmzeafmCYBWDdMzWGFTvsyXtA&index=9'],
        ['en' => 'Machine Hip Thrust', 'fr' => 'Hip thrust à la machine', 'muscle' => Muscle::Glutes, 'secondary' => [Muscle::Quadriceps, Muscle::Hamstrings], 'video' => 'https://www.youtube.com/watch?v=lNfpdfbpDA4&list=PLBGM9JaTEmzf5zouirR9C_woHdapqYJgm'],
        ['en' => 'Machine Low Row', 'fr' => 'Tirage bas à la machine', 'muscle' => Muscle::Traps, 'secondary' => [Muscle::Back], 'video' => 'https://www.youtube.com/watch?v=M8Vf5zDSKho&list=PLBGM9JaTEmzeVxzBdioKO5Yq2ZYTz5abU&index=15'],
        ['en' => 'Machine Reverse Fly', 'fr' => 'Oiseau à la machine', 'muscle' => Muscle::Shoulders, 'video' => 'https://www.youtube.com/watch?v=lhlqCY2_o0c&list=PLBGM9JaTEmzdu-38N1dncOZqZC7eCVV6u&index=13'],
        ['en' => 'Nunez Curl', 'fr' => 'Curl Nunez', 'muscle' => Muscle::Biceps, 'video' => 'https://www.youtube.com/watch?v=22__zxN27ZU&list=PLBGM9JaTEmzeCbimO89v4RrUYGNELZNAC&index=10'],
        ['en' => 'Overhead Cable Extension', 'fr' => 'Extension triceps à la poulie au-dessus de la tête', 'muscle' => Muscle::Triceps, 'video' => 'https://www.youtube.com/watch?v=7wBAUfwsZs4&list=PLBGM9JaTEmzetlP9pHcm-beyKZzsMd5ze&index=6'],
        ['en' => 'Partials DB Lateral Raise', 'fr' => 'Élévations latérales partielles haltères', 'muscle' => Muscle::Shoulders, 'video' => 'https://www.youtube.com/watch?v=pI-TbyzeT58&list=PLBGM9JaTEmzdu-38N1dncOZqZC7eCVV6u&index=17'],
        ['en' => 'Pendulum Squat', 'fr' => 'Pendulum squat', 'muscle' => Muscle::Quadriceps, 'secondary' => [Muscle::Glutes]],
        ['en' => 'Press Down Cable', 'fr' => 'Extension triceps à la poulie haute', 'muscle' => Muscle::Triceps, 'video' => 'https://www.youtube.com/watch?v=mOsvG-JZYtw&list=PLBGM9JaTEmzetlP9pHcm-beyKZzsMd5ze&index=4'],
        ['en' => 'RDL', 'fr' => 'Soulevé de terre roumain', 'muscle' => Muscle::Hamstrings, 'secondary' => [Muscle::Glutes, Muscle::Spinal], 'video' => 'https://www.youtube.com/watch?v=MYC_fhxkfSM&list=PLBGM9JaTEmzcZdB6b5T3DS3ANZbXifJZE&index=9'],
        ['en' => 'Reverse Band High Incline Smith Press', 'fr' => 'Développé incliné haut à la Smith avec élastiques', 'muscle' => Muscle::Shoulders, 'secondary' => [Muscle::Chest, Muscle::Triceps], 'video' => 'https://www.youtube.com/watch?v=zoORKlLr8UU&list=PLBGM9JaTEmzdu-38N1dncOZqZC7eCVV6u&index=3'],
        ['en' => 'Rollers Fly', 'fr' => 'Écarté à la poulie', 'muscle' => Muscle::Chest, 'video' => 'https://www.youtube.com/watch?v=7wyDoWiASLQ&list=PLBGM9JaTEmzeafmCYBWDdMzWGFTvsyXtA'],
        ['en' => 'Run', 'fr' => 'Course à pied', 'muscle' => Muscle::Quadriceps, 'secondary' => [Muscle::Hamstrings, Muscle::Calves]],
        ['en' => 'Standing Calves Raise', 'fr' => 'Extensions mollets debout', 'muscle' => Muscle::Calves, 'video' => 'https://www.youtube.com/watch?v=xnrGi6AN3QA&list=PLBGM9JaTEmzctJ7Ka67PtodXwf7OgMvsA&index=5'],
        ['en' => 'Swiss Ball Crunch', 'fr' => 'Crunch sur swiss ball', 'muscle' => Muscle::Abs, 'video' => 'https://www.youtube.com/watch?v=UnJz9FDQXig&list=PLBGM9JaTEmzc0YPs_MM52e79oqq6-Al4V&index=3'],
        ['en' => 'Toes To Bar', 'fr' => 'Toes to bar', 'muscle' => Muscle::Abs, 'video' => 'https://www.youtube.com/watch?v=fAc2BCpCChI&list=PLBGM9JaTEmzc0YPs_MM52e79oqq6-Al4V&index=5'],
        ['en' => 'Unilateral Cable Lateral Raise', 'fr' => 'Élévation latérale unilatérale à la poulie', 'muscle' => Muscle::Shoulders, 'video' => 'https://www.youtube.com/watch?v=6gibKuwscZY&list=PLBGM9JaTEmzdu-38N1dncOZqZC7eCVV6u&index=18'],
        ['en' => 'Walking DB Lunges', 'fr' => 'Fentes marchées haltères', 'muscle' => Muscle::Quadriceps, 'secondary' => [Muscle::Glutes], 'video' => 'https://www.youtube.com/watch?v=FmZl7QLcb3c&list=PLBGM9JaTEmzfFhJnT1941aVg7llsNH2AE&index=1'],
        ['en' => 'Wide Grip Pull Down', 'fr' => 'Tirage vertical prise large', 'muscle' => Muscle::Back, 'video' => 'https://www.youtube.com/watch?v=UD4U-pvhyo0&list=PLBGM9JaTEmzeVxzBdioKO5Yq2ZYTz5abU&index=4'],
        ['en' => 'Wide Grip Pull Up', 'fr' => 'Tractions prise large', 'muscle' => Muscle::Back, 'secondary' => [Muscle::Biceps], 'video' => 'https://www.youtube.com/watch?v=H507axIk8vE&list=PLBGM9JaTEmzeVxzBdioKO5Yq2ZYTz5abU&index=19'],
    ];

    public function load(ObjectManager $manager): void
    {
        foreach (self::EXERCISES as $data) {
            $exercise = new Exercise(null, $data['muscle'])
                ->setNameEn($data['en'])
                ->setNameFr($data['fr'])
                ->setSecondaryMuscles($data['secondary'] ?? [])
                ->setYoutubeUrl($data['video'] ?? null);

            $manager->persist($exercise);
        }

        $manager->flush();
    }
}
