<?php declare(strict_types=1);

namespace Yireo\EventsLogger\Test\Integration;

use Magento\Config\Model\Config\Source\Yesno;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\Section;
use Magento\Framework\Acl\AclResource\ProviderInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
class AdminConfigTest extends TestCase
{
    public function testSectionIsAddedToAdvancedTab(): void
    {
        $section = $this->getStructure()->getElement('yireo_events_logger');

        $this->assertInstanceOf(Section::class, $section);
        $this->assertSame('advanced', $section->getAttribute('tab'));
        $this->assertSame('Yireo_EventsLogger::config', $section->getAttribute('resource'));
    }

    public function testEnabledFieldIsYesNoInDefaultScopeOnly(): void
    {
        $field = $this->getStructure()->getElement('yireo_events_logger/general/enabled');

        $this->assertInstanceOf(Field::class, $field);
        $this->assertSame('select', $field->getType());
        $this->assertSame(Yesno::class, $field->getAttribute('source_model'));
        $this->assertTrue($field->showInDefault());
        $this->assertFalse($field->showInWebsite());
        $this->assertFalse($field->showInStore());
    }

    public function testAclResourceIsChildOfConfigResource(): void
    {
        $resources = Bootstrap::getObjectManager()->get(ProviderInterface::class)->getAclResources();

        $this->assertSame(
            [
                'Magento_Backend::admin',
                'Magento_Backend::stores',
                'Magento_Backend::stores_settings',
                'Magento_Config::config',
                'Yireo_EventsLogger::config',
            ],
            $this->findResourcePath($resources, 'Yireo_EventsLogger::config')
        );
    }

    private function findResourcePath(array $resources, string $resourceId): array
    {
        foreach ($resources as $resource) {
            if ($resource['id'] === $resourceId) {
                return [$resourceId];
            }

            $path = $this->findResourcePath($resource['children'] ?? [], $resourceId);
            if (!empty($path)) {
                return [$resource['id'], ...$path];
            }
        }

        return [];
    }

    private function getStructure(): Structure
    {
        return Bootstrap::getObjectManager()->get(Structure::class);
    }
}
