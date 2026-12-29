<?php declare(strict_types=1);

namespace Tagging\GTM\Test\Integration\Util;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Area;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\State as AppState;
use PHPUnit\Framework\TestCase;
use Tagging\GTM\Config\Config;
use Tagging\GTM\DataLayer\Mapper\ProductDataMapper;
use Tagging\GTM\Test\Integration\FixtureTrait\CreateProduct;
use Tagging\GTM\Util\PriceVisibility;

/**
 * The visitor is a guest in these tests, so the customer group is NOT LOGGED IN (0).
 *
 * @magentoAppArea frontend
 */
class PriceVisibilityTest extends TestCase
{
    use CreateProduct;

    /**
     * @magentoConfigFixture current_store GTM/settings/enabled 1
     * @magentoAppArea frontend
     * @magentoAppIsolation enabled
     */
    public function testPriceIsExposedWhenTheFeatureIsDisabled()
    {
        $this->assertTrue($this->getPriceVisibility()->isAllowed());

        $productData = $this->mapProduct();
        $this->assertArrayHasKey('price', $productData);
        $this->assertGreaterThan(0, $productData['price']);
    }

    /**
     * @magentoConfigFixture current_store GTM/settings/enabled 1
     * @magentoConfigFixture current_store GTM/price_visibility/enabled 1
     * @magentoConfigFixture current_store GTM/price_visibility/customer_groups 0
     * @magentoConfigFixture current_store GTM/price_visibility/mode remove
     * @magentoAppArea frontend
     * @magentoAppIsolation enabled
     */
    public function testPriceIsLeftOutForAGuestInRemoveMode()
    {
        $this->assertFalse($this->getPriceVisibility()->isAllowed());
        $this->assertArrayNotHasKey('price', $this->mapProduct());
    }

    /**
     * @magentoConfigFixture current_store GTM/settings/enabled 1
     * @magentoConfigFixture current_store GTM/price_visibility/enabled 1
     * @magentoConfigFixture current_store GTM/price_visibility/customer_groups 0
     * @magentoConfigFixture current_store GTM/price_visibility/mode zero
     * @magentoAppArea frontend
     * @magentoAppIsolation enabled
     */
    public function testPriceIsZeroedForAGuestInZeroMode()
    {
        $this->assertFalse($this->getPriceVisibility()->isAllowed());

        $productData = $this->mapProduct();
        $this->assertArrayHasKey('price', $productData);
        $this->assertEquals(0.0, $productData['price']);
    }

    /**
     * A guest is in group 0, so selecting only group 1 must leave the price alone.
     *
     * @magentoConfigFixture current_store GTM/settings/enabled 1
     * @magentoConfigFixture current_store GTM/price_visibility/enabled 1
     * @magentoConfigFixture current_store GTM/price_visibility/customer_groups 1
     * @magentoConfigFixture current_store GTM/price_visibility/mode remove
     * @magentoAppArea frontend
     * @magentoAppIsolation enabled
     */
    public function testPriceIsExposedForACustomerGroupThatIsNotSelected()
    {
        $this->assertTrue($this->getPriceVisibility()->isAllowed());

        $productData = $this->mapProduct();
        $this->assertArrayHasKey('price', $productData);
        $this->assertGreaterThan(0, $productData['price']);
    }

    /**
     * The Luma checkout saves its shipping and payment step over REST, so the add_shipping_info and
     * add_payment_info events are built in the webapi_rest area and handed to the browser
     * afterwards through the gtm_checkout customer data section. Guarding the frontend area alone
     * left every cart price and the order total readable in the console on the checkout page.
     *
     * The area code is stubbed rather than switched through the app area annotation:
     * reinitialising the application for another area inside this suite disturbs the sandbox cache
     * directory that the other integration tests rely on. Everything else here is the real thing,
     * so the config and the customer group are resolved exactly as they are on a live store.
     *
     * @magentoConfigFixture current_store GTM/settings/enabled 1
     * @magentoConfigFixture current_store GTM/price_visibility/enabled 1
     * @magentoConfigFixture current_store GTM/price_visibility/customer_groups 0
     * @magentoConfigFixture current_store GTM/price_visibility/mode remove
     */
    public function testPriceIsHiddenInTheCheckoutRestArea()
    {
        $priceVisibility = $this->getPriceVisibilityForArea(Area::AREA_WEBAPI_REST);

        $this->assertFalse($priceVisibility->isAllowed());
        $this->assertNull($priceVisibility->filter(89.95));
    }

    /**
     * The order_created webhook is retried from a cron job, which must keep the real amounts.
     *
     * @magentoConfigFixture current_store GTM/settings/enabled 1
     * @magentoConfigFixture current_store GTM/price_visibility/enabled 1
     * @magentoConfigFixture current_store GTM/price_visibility/customer_groups 0
     * @magentoConfigFixture current_store GTM/price_visibility/mode remove
     */
    public function testPriceIsKeptInTheCronArea()
    {
        $priceVisibility = $this->getPriceVisibilityForArea(Area::AREA_CRONTAB);

        $this->assertTrue($priceVisibility->isAllowed());
        $this->assertSame(89.95, $priceVisibility->filter(89.95));
    }

    /**
     * The real Config, customer session and checkout session, with only the area code stubbed.
     *
     * @param string $areaCode
     * @return PriceVisibility
     */
    private function getPriceVisibilityForArea(string $areaCode): PriceVisibility
    {
        $objectManager = ObjectManager::getInstance();

        $appState = $this->createMock(AppState::class);
        $appState->method('getAreaCode')->willReturn($areaCode);

        return new PriceVisibility(
            $objectManager->get(Config::class),
            $objectManager->get(CustomerSession::class),
            $objectManager->get(CheckoutSession::class),
            $appState
        );
    }

    /**
     * @return array
     */
    private function mapProduct(): array
    {
        /** @var ProductInterface $product */
        $product = $this->createProduct(1);
        $productDataMapper = ObjectManager::getInstance()->get(ProductDataMapper::class);

        return $productDataMapper->mapByProduct($product);
    }

    /**
     * @return PriceVisibility
     */
    private function getPriceVisibility(): PriceVisibility
    {
        return ObjectManager::getInstance()->get(PriceVisibility::class);
    }
}
