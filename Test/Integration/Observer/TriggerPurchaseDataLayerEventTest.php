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
     * Magento/Checkout/_files/orders.php is used rather than Magento/Sales/_files/order.php because that one
     * pulls in Magento/Catalog/_files/product_simple.php. Saving a product cleans the catalog cache by tag,
     * and on the empty cache of a fresh test sandbox the file backend warns on every missing tag file
     * (Cm_Cache_Backend_File). TestFramework\Event\Transaction turns any E_WARNING raised while the
     * fixtures run into a test error, so the test failed on warnings that have nothing to do with it.
     * This observer only needs an order; it does not need catalog data.
     *
     * @magentoDbIsolation enabled
     * @magentoAppIsolation enabled
     * @magentoAppArea frontend
     * @magentoDataFixture Magento/Checkout/_files/orders.php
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
     * Same fixture choice as testEventExecution above: a catalog product in the fixture makes the
     * framework record cache tag warnings as test errors.
     *
     * @magentoDbIsolation enabled
     * @magentoAppIsolation enabled
     * @magentoAppArea frontend
     * @magentoDataFixture Magento/Checkout/_files/orders.php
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
