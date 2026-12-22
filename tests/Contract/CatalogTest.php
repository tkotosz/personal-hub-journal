<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\BindingPattern;
use App\Domain\Catalog;
use App\Domain\Service;
use App\Infrastructure\InMemory\InMemoryCatalog;
use App\Infrastructure\Platform\PlatformCatalog;
use Closure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function Safe\file_put_contents;
use function Safe\tempnam;
use function Safe\unlink;

/**
 * A contract test: the same services from the in-memory catalog the application tests use and from
 * the file the platform writes; then what only the file can have (missing, broken, odd items).
 */
final class CatalogTest extends TestCase
{
    private static ?string $file = null;

    protected function tearDown(): void
    {
        if (self::$file !== null) {
            unlink(self::$file);
            self::$file = null;
        }
    }

    /** @return iterable<string, array{Closure(): Catalog}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static function (): InMemoryCatalog {
            $catalog = new InMemoryCatalog();
            $catalog->put(new Service('notifier', [self::pattern('*.notification.requested')]));
            $catalog->put(new Service('bills', [
                self::pattern('files.file.created'),
                self::pattern('files.file.moved'),
            ]));
            $catalog->put(new Service('preferences', []));

            return $catalog;
        }];
        yield 'the platform\'s file' => [static fn (): PlatformCatalog => self::platform('[
            {"name": "notifier", "publishes": "notifier.notification.sent", "consumes": "*.notification.requested"},
            {"name": "bills", "consumes": "files.file.created, files.file.moved"},
            {"name": "preferences", "consumes": ""}
        ]')];
    }

    /** @param Closure(): Catalog $adapter */
    #[DataProvider('adapters')]
    public function testTheServicesAreGivenByNameWithWhatTheyListenTo(Closure $adapter): void
    {
        self::assertEquals([
            new Service('bills', [self::pattern('files.file.created'), self::pattern('files.file.moved')]),
            new Service('notifier', [self::pattern('*.notification.requested')]),
            new Service('preferences', []),
        ], $adapter()->services());
    }

    public function testBeforeThePlatformWroteItThereAreNoServices(): void
    {
        self::assertSame([], new PlatformCatalog('/nowhere/services.json')->services());
    }

    public function testWhatIsNoServiceOrNoPatternIsLeftOut(): void
    {
        $catalog = self::platform('[{"consumes": "a.b"}, "x", {"name": "mail", "consumes": "not one, a.b"}]');

        self::assertEquals([new Service('mail', [self::pattern('a.b')])], $catalog->services());
    }

    public function testABrokenFileThrows(): void
    {
        $this->expectException(RuntimeException::class);

        self::platform('{broken')->services();
    }

    private static function platform(string $json): PlatformCatalog
    {
        self::$file = tempnam(sys_get_temp_dir(), 'catalog');
        file_put_contents(self::$file, $json);

        return new PlatformCatalog(self::$file);
    }

    private static function pattern(string $pattern): BindingPattern
    {
        $read = BindingPattern::from($pattern);

        return $read instanceof BindingPattern ? $read : throw new LogicException("$pattern is no pattern");
    }
}
