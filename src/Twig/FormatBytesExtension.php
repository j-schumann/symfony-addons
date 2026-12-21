<?php

namespace Vrok\SymfonyAddons\Twig;

use Twig\Attribute\AsTwigFilter;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;

class FormatBytesExtension
{
    public function __construct(
        private readonly ?Environment $twig = null,
    ) {
    }

    /**
     * @param int|float $bytes
     * @param int       $precision
     */
    #[AsTwigFilter(name: 'formatBytes')]
    public function formatBytes($bytes, $precision = 2): string
    {
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = (int) min($pow, \count($units) - 1);

        $bytes /= 1024 ** $pow;

        return $this->formatNumber(round($bytes, $precision), $precision).' '.$units[$pow];
    }

    private function formatNumber(float $number, int $precision): string
    {
        // symfony/polyfill-intl-icu also provides a NumberFormatter, but it supports only "en"
        if (!\extension_loaded('intl')) {
            return (string) $number;
        }

        $maxFractionDigits = max($precision, 0);

        if ($this->twig?->hasExtension(IntlExtension::class)) {
            return $this->twig->getExtension(IntlExtension::class)->formatNumber($number, [
                'grouping_used'      => 0,
                'max_fraction_digit' => $maxFractionDigits,
            ]);
        }

        $formatter = new \NumberFormatter(\Locale::getDefault(), \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::GROUPING_USED, 0);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $maxFractionDigits);

        return (string) $formatter->format($number);
    }
}
