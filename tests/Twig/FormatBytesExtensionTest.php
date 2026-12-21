<?php

namespace Vrok\SymfonyAddons\Tests\Twig;

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;
use Twig\Loader\ArrayLoader;
use Vrok\SymfonyAddons\Twig\FormatBytesExtension;

final class FormatBytesExtensionTest extends KernelTestCase
{
    private ?string $defaultLocale = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (\extension_loaded('intl')) {
            $this->defaultLocale = \Locale::getDefault();
            \Locale::setDefault('en');
        }
    }

    protected function tearDown(): void
    {
        if (null !== $this->defaultLocale) {
            \Locale::setDefault($this->defaultLocale);
        }

        parent::tearDown();
    }

    public function testFormatBytes(): void
    {
        $ext = new FormatBytesExtension();

        $result = $ext->formatBytes(10);
        self::assertSame('10 B', $result);

        $result = $ext->formatBytes(1024);
        self::assertSame('1 KiB', $result);

        $result = $ext->formatBytes(10000);
        self::assertSame('9.77 KiB', $result);

        $result = $ext->formatBytes(10000, 1);
        self::assertSame('9.8 KiB', $result);

        $result = $ext->formatBytes(10000, 0);
        self::assertSame('10 KiB', $result);

        $result = $ext->formatBytes(100000);
        self::assertSame('97.66 KiB', $result);

        $result = $ext->formatBytes(1000000);
        self::assertSame('976.56 KiB', $result);

        $result = $ext->formatBytes(2000000);
        self::assertSame('1.91 MiB', $result);

        $result = $ext->formatBytes(10000000);
        self::assertSame('9.54 MiB', $result);

        $result = $ext->formatBytes(1000000000);
        self::assertSame('953.67 MiB', $result);

        $result = $ext->formatBytes(10000000000);
        self::assertSame('9.31 GiB', $result);

        $result = $ext->formatBytes(2000000000000);
        self::assertSame('1.82 TiB', $result);
    }

    #[RequiresPhpExtension('intl')]
    public function testFormatBytesWithDecimalCommaLocale(): void
    {
        \Locale::setDefault('de');
        $ext = new FormatBytesExtension();

        self::assertSame('9,77 KiB', $ext->formatBytes(10000));
        self::assertSame('1 KiB', $ext->formatBytes(1024));
        self::assertSame('1023 B', $ext->formatBytes(1023));
        self::assertSame('10 KiB', $ext->formatBytes(10000, 0));
        self::assertSame('9,8 KiB', $ext->formatBytes(10000, 1));
        self::assertSame('9,7656 KiB', $ext->formatBytes(10000, 4));
    }

    #[RequiresPhpExtension('intl')]
    public function testFormatBytesWithIntlExtension(): void
    {
        \Locale::setDefault('de');
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension(new IntlExtension());
        $ext = new FormatBytesExtension($twig);

        self::assertSame('9,77 KiB', $ext->formatBytes(10000));
        self::assertSame('1 KiB', $ext->formatBytes(1024));
        self::assertSame('1023 B', $ext->formatBytes(1023));
        self::assertSame('9,7656 KiB', $ext->formatBytes(10000, 4));

        \Locale::setDefault('en');
        self::assertSame('9.77 KiB', $ext->formatBytes(10000));
    }

    #[RequiresPhpExtension('intl')]
    public function testFilterUsesNumberFormatterPrototype(): void
    {
        $prototype = new \NumberFormatter('en', \NumberFormatter::DECIMAL);
        $prototype->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 2);

        /** @var Environment $twig */
        $twig = self::getContainer()->get('twig');
        $twig->addExtension(new IntlExtension(null, $prototype));

        self::assertSame(
            '1.00 KiB, 1023.00 B',
            $twig->createTemplate('{{ 1024|formatBytes }}, {{ 1023|formatBytes }}')->render()
        );
    }

    public function testFilterIsRegistered(): void
    {
        /** @var Environment $twig */
        $twig = self::getContainer()->get('twig');

        self::assertSame(
            '9.77 KiB',
            $twig->createTemplate('{{ 10000|formatBytes }}')->render()
        );
    }
}
