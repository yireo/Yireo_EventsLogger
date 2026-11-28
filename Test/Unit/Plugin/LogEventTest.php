<?php declare(strict_types=1);

namespace Yireo\EventsLogger\Test\Unit\Plugin;

use Magento\Framework\Event\Manager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Yireo\EventsLogger\Config\Config;
use Yireo\EventsLogger\Plugin\LogEvent;

class LogEventTest extends TestCase
{
    public function testDoesNotLogWhenDisabled(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('debug');

        $this->getPlugin($logger, $this->getConfig(false))->beforeDispatch($this->getManager(), 'foo_bar');
    }

    public function testLogsEventNameWhenEnabled(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('debug')->with('foo_bar');

        $this->getPlugin($logger, $this->getConfig(true))
            ->beforeDispatch($this->getManager(), 'foo_bar', ['key' => 'value']);
    }

    public function testStripsControlCharactersFromEventName(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('debug')->with('foobarforged');

        $this->getPlugin($logger, $this->getConfig(true))
            ->beforeDispatch($this->getManager(), "foo\r\nbar\x1b\x00forged");
    }

    #[DataProvider('getEventNamesWithNonPrintableCharacters')]
    public function testStripsNonPrintableCharacters(string $eventName, string $expected): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('debug')->with($expected);

        $this->getPlugin($logger, $this->getConfig(true))->beforeDispatch($this->getManager(), $eventName);
    }

    public static function getEventNamesWithNonPrintableCharacters(): array
    {
        return [
            'tab' => ["foo\tbar", 'foobar'],
            'delete' => ["foo\x7Fbar", 'foobar'],
            'utf-8' => ['café_event', 'caf_event'],
            'clean' => ['catalog_product_save_after', 'catalog_product_save_after'],
        ];
    }

    public function testReadsConfigOnEveryDispatch(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturnOnConsecutiveCalls(true, false, true);
        $loggedEvents = [];
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('debug')->willReturnCallback(
            function (string $message) use (&$loggedEvents) {
                $loggedEvents[] = $message;
            }
        );

        $plugin = $this->getPlugin($logger, $config);
        foreach (['first', 'second', 'third'] as $eventName) {
            $plugin->beforeDispatch($this->getManager(), $eventName);
        }

        $this->assertSame(['first', 'third'], $loggedEvents);
    }

    public function testDoesNotRecurseWhenConfigDispatchesEvent(): void
    {
        $loggedEvents = [];
        $manager = $this->getManager();
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('debug')->willReturnCallback(
            function (string $message) use (&$loggedEvents) {
                $loggedEvents[] = $message;
            }
        );
        $config = $this->createStub(Config::class);
        $plugin = $this->getPlugin($logger, $config);
        $config->method('isEnabled')->willReturnCallback(
            function () use ($plugin, $manager) {
                $plugin->beforeDispatch($manager, 'nested_event');
                return true;
            }
        );

        $plugin->beforeDispatch($manager, 'outer_event');

        $this->assertSame(['outer_event'], $loggedEvents);
    }

    #[DataProvider('getNonStringEventNames')]
    public function testIgnoresNonStringEventNames(mixed $eventName): void
    {
        $config = $this->createMock(Config::class);
        $config->expects($this->never())->method('isEnabled');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('debug');

        $this->getPlugin($logger, $config)->beforeDispatch($this->getManager(), $eventName);
    }

    public static function getNonStringEventNames(): array
    {
        return [[null], [42], [['foo']]];
    }

    public function testDoesNotThrowWhenLoggerFails(): void
    {
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('debug')->willThrowException(new RuntimeException('Disk full'));

        $this->getPlugin($logger, $this->getConfig(true))->beforeDispatch($this->getManager(), 'foo_bar');

        $this->addToAssertionCount(1);
    }

    public function testDoesNotThrowWhenConfigFails(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willThrowException(new RuntimeException('No database'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('debug');

        $this->getPlugin($logger, $config)->beforeDispatch($this->getManager(), 'foo_bar');
    }

    public function testLogsAgainAfterFailure(): void
    {
        $loggedEvents = [];
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('debug')->willReturnCallback(
            function (string $message) use (&$loggedEvents) {
                $loggedEvents[] = $message;
                if ($message === 'first') {
                    throw new RuntimeException('Disk full');
                }
            }
        );

        $plugin = $this->getPlugin($logger, $this->getConfig(true));
        $plugin->beforeDispatch($this->getManager(), 'first');
        $plugin->beforeDispatch($this->getManager(), 'second');

        $this->assertSame(['first', 'second'], $loggedEvents);
    }

    public function testDoesNotRecurseWhileLogging(): void
    {
        $loggedEvents = [];
        $manager = $this->getManager();
        $logger = $this->createStub(LoggerInterface::class);
        $plugin = $this->getPlugin($logger, $this->getConfig(true));
        $logger->method('debug')->willReturnCallback(
            function (string $message) use ($plugin, $manager, &$loggedEvents) {
                $loggedEvents[] = $message;
                $plugin->beforeDispatch($manager, 'nested_event');
            }
        );

        $plugin->beforeDispatch($manager, 'outer_event');

        $this->assertSame(['outer_event'], $loggedEvents);
    }

    private function getPlugin(LoggerInterface $logger, Config $config): LogEvent
    {
        return new LogEvent($logger, $config);
    }

    private function getConfig(bool $enabled): Config
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($enabled);

        return $config;
    }

    private function getManager(): Manager
    {
        return $this->createStub(Manager::class);
    }
}
