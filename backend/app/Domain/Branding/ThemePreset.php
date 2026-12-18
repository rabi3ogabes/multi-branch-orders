<?php

namespace App\Domain\Branding;

use Carbon\CarbonImmutable;

/**
 * Qatar's occasions, each with a ready look (colours, icon, banner) and its
 * next dates. Islamic dates follow the Umm al-Qura estimate and can move a
 * day with the moon sighting: HQ adjusts them when Qatar announces.
 */
enum ThemePreset: string
{
    case NationalDay = 'national_day';
    case SportDay = 'sport_day';
    case Ramadan = 'ramadan';
    case Garangao = 'garangao';
    case EidAlFitr = 'eid_al_fitr';
    case EidAlAdha = 'eid_al_adha';
    case NewYear = 'new_year';
    case Custom = 'custom';

    /** First day of Ramadan, Eid al-Fitr and Eid al-Adha (estimates). */
    private const ISLAMIC = [
        2026 => ['ramadan' => '2026-02-18', 'fitr' => '2026-03-20', 'adha' => '2026-05-27'],
        2027 => ['ramadan' => '2027-02-08', 'fitr' => '2027-03-10', 'adha' => '2027-05-16'],
        2028 => ['ramadan' => '2028-01-28', 'fitr' => '2028-02-26', 'adha' => '2028-05-05'],
        2029 => ['ramadan' => '2029-01-16', 'fitr' => '2029-02-14', 'adha' => '2029-04-24'],
        2030 => ['ramadan' => '2030-01-06', 'fitr' => '2030-02-04', 'adha' => '2030-04-13'],
    ];

    public function label(): string
    {
        return match ($this) {
            self::NationalDay => 'Qatar National Day',
            self::SportDay => 'National Sport Day',
            self::Ramadan => 'Ramadan',
            self::Garangao => 'Garangao',
            self::EidAlFitr => 'Eid al-Fitr',
            self::EidAlAdha => 'Eid al-Adha',
            self::NewYear => 'New Year',
            self::Custom => 'Custom event',
        };
    }

    /**
     * The look the preset starts with.
     *
     * @return array{name_en: string, name_ar: string, headline_en: string, headline_ar: string, primary_color: string, accent_color: string, icon: string}
     */
    public function look(): array
    {
        return match ($this) {
            self::NationalDay => ['name_en' => 'Qatar National Day', 'name_ar' => 'اليوم الوطني', 'headline_en' => 'Happy National Day, Qatar 🇶🇦', 'headline_ar' => 'كل عام وقطر بخير 🇶🇦', 'primary_color' => '#8A1538', 'accent_color' => '#FFFFFF', 'icon' => AppIcon::NationalDay->value],
            self::SportDay => ['name_en' => 'National Sport Day', 'name_ar' => 'اليوم الرياضي', 'headline_en' => 'Move today, feast tonight', 'headline_ar' => 'تحرّك اليوم، واستمتع الليلة', 'primary_color' => '#0E7C66', 'accent_color' => '#F2B705', 'icon' => AppIcon::Default->value],
            self::Ramadan => ['name_en' => 'Ramadan', 'name_ar' => 'رمضان', 'headline_en' => 'Ramadan Kareem: iftar and suhoor, delivered', 'headline_ar' => 'رمضان كريم: الإفطار والسحور حتى بابك', 'primary_color' => '#1E2A55', 'accent_color' => '#D4A24E', 'icon' => AppIcon::Ramadan->value],
            self::Garangao => ['name_en' => 'Garangao', 'name_ar' => 'القرنقعوه', 'headline_en' => 'Happy Garangao! Sweets for the little ones', 'headline_ar' => 'قرنقعوه قرقاعوه! حلاوة للصغار', 'primary_color' => '#6B2FA3', 'accent_color' => '#F2B705', 'icon' => AppIcon::Ramadan->value],
            self::EidAlFitr => ['name_en' => 'Eid al-Fitr', 'name_ar' => 'عيد الفطر', 'headline_en' => 'Eid Mubarak: feasts for the whole family', 'headline_ar' => 'عيد مبارك: ولائم للعائلة كلها', 'primary_color' => '#0F6E5A', 'accent_color' => '#D4A24E', 'icon' => AppIcon::Eid->value],
            self::EidAlAdha => ['name_en' => 'Eid al-Adha', 'name_ar' => 'عيد الأضحى', 'headline_en' => 'Eid al-Adha Mubarak', 'headline_ar' => 'عيد أضحى مبارك', 'primary_color' => '#0F5E73', 'accent_color' => '#D4A24E', 'icon' => AppIcon::Eid->value],
            self::NewYear => ['name_en' => 'New Year', 'name_ar' => 'رأس السنة', 'headline_en' => 'A new year of good food', 'headline_ar' => 'سنة جديدة بأطيب الأكل', 'primary_color' => '#1C1714', 'accent_color' => '#D4A24E', 'icon' => AppIcon::Default->value],
            self::Custom => ['name_en' => '', 'name_ar' => '', 'headline_en' => '', 'headline_ar' => '', 'primary_color' => '#8A1538', 'accent_color' => '#D4A24E', 'icon' => AppIcon::Default->value],
        };
    }

    /**
     * The next window (Doha time) that hasn't ended by [$from], or null when
     * it can't be worked out (a custom event, or beyond the known years).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public function nextWindow(?CarbonImmutable $from = null): ?array
    {
        $from = ($from ?? CarbonImmutable::now())->setTimezone('Asia/Qatar');
        for ($year = (int) $from->year; $year <= (int) $from->year + 1; $year++) {
            $window = $this->windowIn($year);
            if ($window !== null && $window[1]->greaterThan($from)) {
                return $window;
            }
        }

        return null;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null */
    private function windowIn(int $year): ?array
    {
        $day = fn (string $date) => CarbonImmutable::parse($date, 'Asia/Qatar')->startOfDay();
        $islamic = self::ISLAMIC[$year] ?? null;

        return match ($this) {
            // The week of celebrations up to 18 December, through the day itself.
            self::NationalDay => [$day("$year-12-11"), $day("$year-12-19")],
            self::SportDay => [($d = $day("$year-02-01")->modify('second tuesday of february '.$year)), $d->addDay()],
            self::Ramadan => $islamic === null ? null : [$day($islamic['ramadan'])->subDay(), $day($islamic['fitr'])],
            self::Garangao => $islamic === null ? null : [($g = $day($islamic['ramadan'])->addDays(13)), $g->addDays(2)],
            self::EidAlFitr => $islamic === null ? null : [$day($islamic['fitr']), $day($islamic['fitr'])->addDays(3)],
            self::EidAlAdha => $islamic === null ? null : [$day($islamic['adha'])->subDay(), $day($islamic['adha'])->addDays(4)],
            self::NewYear => [$day("$year-12-31"), $day(($year + 1).'-01-02')],
            self::Custom => null,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $p) => [$p->value => $p->label()])->all();
    }
}
