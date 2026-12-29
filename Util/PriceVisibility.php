<?php declare(strict_types=1);

namespace Tagging\GTM\Util;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Area;
use Magento\Framework\App\State as AppState;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Tagging\GTM\Config\Config;
use Tagging\GTM\Model\Config\Source\HidePriceMode;

/**
 * Decides whether prices may be exposed in the dataLayer for the current visitor.
 *
 * B2B stores that only show prices to logged in (or approved) customers must not leak those prices
 * through the dataLayer either: everything that ends up in the dataLayer is readable in the page
 * source and in the browser console.
 *
 * This guards everything that reaches a browser, which is more than the frontend area alone. The
 * Luma checkout saves its shipping and payment step over REST, through
 * Magento\Checkout\Api\ShippingInformationManagementInterface and
 * PaymentInformationManagementInterface, so the add_shipping_info and add_payment_info events are
 * built in the webapi_rest area and handed to the browser afterwards through the gtm_checkout
 * customer data section. Guarding the frontend area alone would leave every cart price and the
 * order total readable in the console on the checkout page.
 *
 * Contexts that never reach a browser keep the real amounts: the cron job that retries failed
 * webhooks and the admin panel have no storefront area code. Order data keeps its real amounts
 * everywhere, in any area - OrderItemDataMapper takes the price from the order item itself and
 * overwrites whatever the product mapper produced - so the purchase and refund events and the
 * order_created webhook are unaffected by this class.
 */
class PriceVisibility
{
    /**
     * The areas a visitor's browser is served from, directly or over the checkout's own REST calls.
     */
    private const STOREFRONT_AREAS = [
        Area::AREA_FRONTEND,
        Area::AREA_WEBAPI_REST,
    ];

    private Config $config;
    private CustomerSession $customerSession;
    private CheckoutSession $checkoutSession;
    private AppState $appState;

    /**
     * @param Config $config
     * @param CustomerSession $customerSession
     * @param CheckoutSession $checkoutSession
     * @param AppState $appState
     */
    public function __construct(
        Config $config,
        CustomerSession $customerSession,
        CheckoutSession $checkoutSession,
        AppState $appState
    ) {
        $this->config = $config;
        $this->customerSession = $customerSession;
        $this->checkoutSession = $checkoutSession;
        $this->appState = $appState;
    }

    /**
     * Whether prices may be added to the dataLayer for the current visitor
     *
     * @return bool
     */
    public function isAllowed(): bool
    {
        if (false === $this->config->isHidePricesEnabled()) {
            return true;
        }

        if (false === $this->isStorefront()) {
            return true;
        }

        $hiddenForCustomerGroups = $this->config->getHidePricesCustomerGroups();
        if (empty($hiddenForCustomerGroups)) {
            return true;
        }

        return !in_array($this->getCustomerGroupId(), $hiddenForCustomerGroups, true);
    }

    /**
     * Whether a hidden price should be left out of the dataLayer instead of being sent as 0
     *
     * @return bool
     */
    public function isRemoveMode(): bool
    {
        return $this->config->getHidePricesMode() === HidePriceMode::MODE_REMOVE;
    }

    /**
     * Return the price to expose, or null when the key should be left out of the dataLayer entirely
     *
     * @param float|null $price
     * @return float|null
     */
    public function filter(?float $price): ?float
    {
        if ($this->isAllowed()) {
            return $price;
        }

        return $this->isRemoveMode() ? null : 0.0;
    }

    /**
     * The customer group of the current visitor.
     *
     * The quote is asked first: the customer session is not reliably populated in the webapi_rest
     * area, where the checkout events are built, but the quote carries the customer group in both
     * the guest and the logged in flow. Away from the checkout there is usually no quote yet and
     * the customer session answers instead; where both exist Magento keeps them in step.
     *
     * @return int
     */
    private function getCustomerGroupId(): int
    {
        $quoteCustomerGroupId = $this->getQuoteCustomerGroupId();
        if (null !== $quoteCustomerGroupId) {
            return $quoteCustomerGroupId;
        }

        return (int)$this->customerSession->getCustomerGroupId();
    }

    /**
     * The customer group on the active quote, or null when there is no quote to ask
     *
     * @return int|null
     */
    private function getQuoteCustomerGroupId(): ?int
    {
        try {
            if (false === $this->checkoutSession->hasQuote()) {
                return null;
            }

            $customerGroupId = $this->checkoutSession->getQuote()->getCustomerGroupId();
        } catch (NoSuchEntityException | LocalizedException $exception) {
            return null;
        }

        return null === $customerGroupId ? null : (int)$customerGroupId;
    }

    /**
     * Whether the current area is one a visitor's browser is served from
     *
     * @return bool
     */
    private function isStorefront(): bool
    {
        try {
            return in_array($this->appState->getAreaCode(), self::STOREFRONT_AREAS, true);
        } catch (LocalizedException $localizedException) {
            return false;
        }
    }
}
