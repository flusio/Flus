<?php

namespace App\twig;

use App\utils;
use Twig\Attribute\AsTwigFilter;

class FormattersExtension
{
    /**
     * Format a number accordingly to the current locale
     */
    #[AsTwigFilter('format_number')]
    public static function formatNumber(int|float $number): string
    {
        $locale = utils\Locale::currentLocale();
        $formatter = new \NumberFormatter($locale, \NumberFormatter::DEFAULT_STYLE);

        $formatted_number = $formatter->format($number);

        if ($formatted_number === false) {
            throw new \Exception(
                $formatter->getErrorMessage(),
                $formatter->getErrorCode()
            );
        }

        return $formatted_number;
    }

    /**
     * Return the given reading time as a human-readable string.
     */
    #[AsTwigFilter('format_reading_time', isSafe: ['html'])]
    public static function formatReadingTime(int $reading_time): string
    {
        if ($reading_time < 1) {
            return \Minz\Template\TwigExtension::translate('< 1 min');
        } else {
            return \Minz\Template\TwigExtension::translate('%s&nbsp;min', [
                self::formatNumber($reading_time),
            ]);
        }
    }

    /**
     * Format the given time accordingly to the current locale.
     */
    #[AsTwigFilter('format_time')]
    public static function formatTime(\DateTimeInterface $date): string
    {
        $format = \Minz\Template\TwigExtension::translate('h:mm a');
        return \Minz\Template\TwigExtension::translateDate($date, $format);
    }

    /**
     * Format the time elapsed since the given date (e.g. "3 hours ago").
     */
    #[AsTwigFilter('format_relative_time')]
    public static function formatRelativeTime(\DateTimeInterface $date): string
    {
        $interval = $date->diff(\Minz\Time::now());

        if ($interval->y > 0) {
            return \Minz\Template\TwigExtension::translate(
                '%d year ago',
                '%d years ago',
                $interval->y,
                [$interval->y],
            );
        }

        if ($interval->m > 0) {
            return \Minz\Template\TwigExtension::translate(
                '%d month ago',
                '%d months ago',
                $interval->m,
                [$interval->m],
            );
        }

        if ($interval->d > 0) {
            return \Minz\Template\TwigExtension::translate(
                '%d day ago',
                '%d days ago',
                $interval->d,
                [$interval->d],
            );
        }

        if ($interval->h > 0) {
            return \Minz\Template\TwigExtension::translate(
                '%d hour ago',
                '%d hours ago',
                $interval->h,
                [$interval->h],
            );
        }

        if ($interval->i > 0) {
            return \Minz\Template\TwigExtension::translate(
                '%d minute ago',
                '%d minutes ago',
                $interval->i,
                [$interval->i],
            );
        }

        return _('just now');
    }

    /**
     * Format the given day, mentioning if it is today or yesterday.
     *
     * The year is displayed only if it is not the current one.
     */
    #[AsTwigFilter('format_day')]
    public static function formatDay(\DateTimeInterface $date): string
    {
        // DateTime::format() uses the timezone of the date, while
        // translateDate() uses the default one. The days must be compared in
        // the timezone in which they are displayed.
        $day = \Minz\Template\TwigExtension::translateDate($date, 'y-MM-dd');
        $today = \Minz\Time::now()->format('Y-m-d');
        $yesterday = \Minz\Time::ago(1, 'day')->format('Y-m-d');
        $is_current_year = substr($day, 0, 4) === substr($today, 0, 4);

        $format = $is_current_year ? 'EEEE d MMMM' : 'EEEE d MMMM y';
        $formatted_date = \Minz\Template\TwigExtension::translateDate($date, $format);

        if ($day === $today) {
            return \Minz\Template\TwigExtension::translate('Today, %s', [$formatted_date]);
        }

        if ($day === $yesterday) {
            return \Minz\Template\TwigExtension::translate('Yesterday, %s', [$formatted_date]);
        }

        return $formatted_date;
    }

    /**
     * Format a publication frequency.
     *
     * It displays the frequency in priority by day, then week, month or year,
     * depending on the first frequency that is greater or equal to 1.
     */
    #[AsTwigFilter('format_publication_frequency')]
    public static function formatPublicationFrequency(int $frequency_per_year): string
    {
        $frequency_per_day = (int) floor($frequency_per_year / 365);
        $frequency_per_week = (int) floor($frequency_per_year / 52);
        $frequency_per_month = (int) floor($frequency_per_year / 12);

        if ($frequency_per_day > 0) {
            return \Minz\Template\TwigExtension::translate(
                '%d link per day',
                '%d links per day',
                $frequency_per_day,
                [$frequency_per_day]
            );
        }

        if ($frequency_per_week > 0) {
            return \Minz\Template\TwigExtension::translate(
                '%d link per week',
                '%d links per week',
                $frequency_per_week,
                [$frequency_per_week],
            );
        }

        if ($frequency_per_month > 0) {
            return \Minz\Template\TwigExtension::translate(
                '%d link per month',
                '%d links per month',
                $frequency_per_month,
                [$frequency_per_month],
            );
        }

        if ($frequency_per_year > 0) {
            return \Minz\Template\TwigExtension::translate(
                '%d link per year',
                '%d links per year',
                $frequency_per_year,
                [$frequency_per_year],
            );
        }

        return \Minz\Template\TwigExtension::translate('Inactive');
    }

    /**
     * Format the given date in ISO-8601.
     */
    #[AsTwigFilter('date_iso')]
    public static function formatDateToIso8601(\DateTimeInterface $date): string
    {
        return $date->format(\DateTime::ATOM);
    }
}
