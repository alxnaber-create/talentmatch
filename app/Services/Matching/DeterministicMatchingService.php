<?php

namespace App\Services\Matching;

use App\Models\Application;
use App\Models\ApplicationScorecard;
use Illuminate\Support\Str;

class DeterministicMatchingService
{
    private const LEVELS = ['A1' => 1, 'A2' => 2, 'B1' => 3, 'B2' => 4, 'C1' => 5, 'C2' => 6];

    public function calculate(Application $application): ApplicationScorecard
    {
        $application->loadMissing(['jobOffer.requirements', 'candidateProfile']);
        $profile = $application->candidateProfile;
        $requirements = $application->jobOffer->requirements()->orderBy('id')->get();
        $totalWeight = 0;
        $earnedWeight = 0;
        $breakdown = [];

        foreach ($requirements as $requirement) {
            $weight = max(1, min(100, (int) $requirement->weight));
            [$status, $evidence] = $this->evaluate(
                (string) $requirement->category,
                (string) $requirement->name,
                $requirement->minimum_level,
                $profile
            );
            if ($status !== 'unverified') {
                $totalWeight += $weight;
                if ($status === 'matched') {
                    $earnedWeight += $weight;
                }
            }
            $breakdown[] = [
                'category' => $requirement->category,
                'criterion' => $requirement->name,
                'importance' => $requirement->importance,
                'weight' => $weight,
                'status' => $status,
                'evidence' => $evidence,
            ];
        }

        $score = $totalWeight > 0 ? (int) round(($earnedWeight / $totalWeight) * 100) : 0;

        return ApplicationScorecard::updateOrCreate(
            ['application_id' => $application->id],
            [
                'score' => $score,
                'breakdown' => $breakdown,
                'algorithm_version' => 'rules-v1',
                'calculated_at' => now(),
            ]
        );
    }

    private function evaluate(string $category, string $criterion, ?string $minimumLevel, $profile): array
    {
        $category = Str::lower($category);
        $needle = Str::lower(trim($criterion));

        if ($category === 'skill' || $category === 'competency') {
            $skills = collect($profile->skills ?? [])->map(fn ($value) => Str::lower(trim((string) $value)));
            return $skills->contains($needle)
                ? ['matched', 'Compétence déclarée dans le profil candidat.']
                : ['missing', 'Compétence non déclarée dans le profil.'];
        }

        if ($category === 'language') {
            $languages = collect($profile->languages ?? []);
            $native = Str::lower((string) $profile->native_language);
            $entry = $languages->first(fn ($item) => Str::lower((string) ($item['code'] ?? '')) === $needle);
            $level = $entry['level'] ?? null;
            if (! $level && $native === $needle) {
                return ['unverified', 'Langue maternelle déclarée par le candidat ; niveau CECR non évalué automatiquement.'];
            }
            if (! $level) {
                return ['missing', 'Niveau non renseigné pour cette langue.'];
            }
            if (! $minimumLevel) {
                return ['matched', 'Langue déclarée ; niveau : ' . $level . '.'];
            }
            $actual = self::LEVELS[Str::upper($level)] ?? 0;
            $required = self::LEVELS[Str::upper($minimumLevel)] ?? 99;
            return $actual >= $required
                ? ['matched', 'Niveau déclaré ' . Str::upper($level) . ' ; minimum requis ' . Str::upper($minimumLevel) . '.']
                : ['missing', 'Niveau déclaré inférieur au minimum requis.'];
        }

        if ($category === 'experience') {
            $years = (int) ($profile->years_experience ?? 0);
            $required = (int) $criterion;
            return $years >= $required
                ? ['matched', $years . ' année(s) déclarée(s) ; ' . $required . ' requise(s).']
                : ['missing', $years . ' année(s) déclarée(s) ; ' . $required . ' requise(s).'];
        }

        return ['unverified', 'Critère non évalué automatiquement par cette version ; vérification humaine nécessaire.'];
    }
}
