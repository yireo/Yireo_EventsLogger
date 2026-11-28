<?php declare(strict_types=1);

namespace Yireo\EventsLogger\Test\Unit\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\EventsLogger\Config\Config;

class ConfigTest extends TestCase
{
    #[DataProvider('getFlagValues')]
    public function testIsEnabledReturnsConfigFlag(bool $flag): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('yireo_events_logger/general/enabled')
            ->willReturn($flag);

        $this->assertSame($flag, (new Config($scopeConfig))->isEnabled());
    }

    public static function getFlagValues(): array
    {
        return [[true], [false]];
    }
}
