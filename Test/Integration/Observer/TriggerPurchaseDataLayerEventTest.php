<?php declare(strict_types=1);

namespace Tagging\GTM\Test\Integration\Observer;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Event\ManagerInterface;
use PHPUnit\Framework\TestCase;
use Tagging\GTM\SessionDataProvider\CheckoutSessionDataProvider;
use Tagging\GTM\Test\Integration\FixtureTrait\GetOrder;

class TriggerPurchaseDataLayerEventTest extends TestCase
{
    use GetOrder;

    /**
     * @magentoDbIsolation enabled
     * @magentoAppIsolation enabled
     * @magentoAppArea frontend
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @return void
     */
    public function testEventExecution()
    {
        ObjectManager::getInstance()->get(CheckoutSessionDataProvider::class)->clear();
        $order = $this->getOrder();

        $eventManager = ObjectManager::getInstance()->get(ManagerInterface::class);
        $eventManager->dispatch('sales_order_place_after', ['order' => $order]);

        $data = ObjectManager::getInstance()->get(CheckoutSessionDataProvider::class)->get();
        $this->assertArrayHasKey('purchase_event', $data);
        $this->assertArrayHasKey('event', $data['purchase_event']);
        $this->assertEquals('trytagging_purchase', $data['purchase_event']['event']);

        // The purchase is queued before the payment result, so it may only go out on the success page:
        // a failed payment returns to the cart or checkout, where the queued event would otherwise be pushed
        $this->assertEquals(
            ['/checkout/onepage/success'],
            $data['purchase_event']['meta']['allowed_pages']
        );
    }

    /**
     * @magentoDbIsolation enabled
     * @magentoAppIsolation enabled
     * @magentoAppArea frontend
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store GTM/advanced/purchase_allowed_pages /checkout/onepage/success,/custom/success/
     * @return void
     */
    public function testEventAllowedPagesFromConfig()
    {
        ObjectManager::getInstance()->get(CheckoutSessionDataProvider::class)->clear();
        $order = $this->getOrder();

        $eventManager = ObjectManager::getInstance()->get(ManagerInterface::class);
        $eventManager->dispatch('sales_order_place_after', ['order' => $order]);

        $data = ObjectManager::getInstance()->get(CheckoutSessionDataProvider::class)->get();
        $this->assertEquals(
            ['/checkout/onepage/success', '/custom/success/'],
            $data['purchase_event']['meta']['allowed_pages']
        );
    }
}