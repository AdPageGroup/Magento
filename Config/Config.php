<?php

declare(strict_types=1);

namespace Tagging\GTM\Config;

use Magento\Cookie\Helper\Cookie as CookieHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\State as AppState;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\UrlInterface;
use Tagging\GTM\DataLayer\Tag\Version;
use Tagging\GTM\Model\Config\Source\HidePriceMode;

class Config implements ArgumentInterface
{
    public const DEFAULT_PURCHASE_ALLOWED_PAGES = '/checkout/onepage/success';

    private ScopeConfigInterface $scopeConfig;
    private CookieHelper $cookieHelper;
    private StoreManagerInterface $storeManager;
    private AppState $appState;
    private Version $version;

    /**
     * Config constructor.
     *
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param CookieHelper $cookieHelper
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        CookieHelper $cookieHelper,
        AppState $appState,
        Version $version
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
        $this->cookieHelper = $cookieHelper;
        $this->appState = $appState;
        $this->version = $version;
    }

    /**
     * Check whether the module is enabled
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        $enabled = (bool)$this->getModuleConfigValue('enabled', false);
        if (false === $enabled) {
            return false;
        }

        return true;
    }

    /**
     * Check if lifetime value calculation is enabled in configuration
     *
     * @return bool
     */
    public function isLifetimeValueEnabled(): bool
    {
        $enabledLifetimeValue = (bool)$this->getModuleConfigValue('lifetime_value', false);
        if (false === $enabledLifetimeValue) {
            return false;
        }

        return true;
    }

    /**
     * Checks if the module should place the GTM code or it is done by the user
     * 
     * @return bool 
     */
    public function isPlacedByPlugin(): bool
    {
        $enabled = (bool)$this->getModuleConfigValue('choose_script_placement', false);
        if (false === $enabled) {
            return true;
        }

        return false;
    }

    /**
     * Checks if loading the container is skipped when it is already on the page, for example
     * because Google tag gateway loaded it
     *
     * @return bool
     */
    public function isDuplicateContainerPrevented(): bool
    {
        return (bool)$this->getModuleConfigValue('prevent_duplicate_container', false);
    }

    /**
     * Checks if the helper script of the tagging domain is placed inline in the page instead of loaded from there.
     * On by default; read with isSetFlag() because getModuleConfigValue() turns a 0 into the default
     *
     * @return bool
     */
    public function isHelperScriptInline(): bool
    {
        try {
            $store = $this->storeManager->getStore();
        } catch (NoSuchEntityException $e) {
            return false;
        }

        return $this->scopeConfig->isSetFlag('GTM/settings/inline_helper_script', ScopeInterface::SCOPE_STORE, $store);
    }

    /**
     *
     * Get the Google tag manager url. Defaults to googletagmanager.com. when field is filled return that url.
     *
     * @return string
     */
    public function getGoogleTagmanagerUrl(): string
    {
        return $this->getModuleConfigValue(
            'serverside_gtm_url',
            ''
        );
    }

    /**
     * Check whether the module is in debugging mode
     *
     * @return bool
     */
    public function isDebug(): bool
    {
        return (bool)$this->getModuleConfigValue('debug');
    }

    /**
     * Return the GA ID
     *
     * @return string
     */
    public function getConfig(): string
    {
        return (string)$this->getModuleConfigValue('config');
    }

    /**
     * @return string[]
     */
    public function getCustomerEavAttributeCodes(): array
    {
        return [
            'email',
            'firstname',
            'middlename',
            'lastname',
            'dob',
            'created_at'
        ];
    }

    /**
     * @return string
     */
    public function getStoreName(): string
    {
        $storeName = (string)$this->getConfigValue('general/store_information/name');
        if (!empty($storeName)) {
            return $storeName;
        }

        return (string)$this->storeManager->getDefaultStoreView()->getName();
    }

    public function getStoreDomain(): string
    {
        return (string)$this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_WEB);
    }

    /**
     * Check whether prices should be hidden in the dataLayer for specific customer groups
     *
     * B2B stores that only reveal prices to logged in (or approved) customers use this to keep those
     * prices out of the dataLayer as well.
     *
     * @return bool
     */
    public function isHidePricesEnabled(): bool
    {
        return (bool)$this->getModuleConfigValuePriceVisibility('enabled', false);
    }

    /**
     * The customer group ids that are not allowed to see prices in the dataLayer
     *
     * @return int[]
     */
    public function getHidePricesCustomerGroups(): array
    {
        $customerGroups = $this->getRawConfigValue('GTM/price_visibility/customer_groups');
        if (!is_string($customerGroups) || $customerGroups === '') {
            return [];
        }

        $customerGroupIds = [];
        foreach (explode(',', $customerGroups) as $customerGroupId) {
            $customerGroupId = trim($customerGroupId);
            if ($customerGroupId === '') {
                continue;
            }

            $customerGroupIds[] = (int)$customerGroupId;
        }

        return $customerGroupIds;
    }

    /**
     * How a hidden price should be represented in the dataLayer
     *
     * @return string
     */
    public function getHidePricesMode(): string
    {
        $mode = (string)$this->getModuleConfigValuePriceVisibility('mode', HidePriceMode::MODE_REMOVE);
        if ($mode !== HidePriceMode::MODE_ZERO) {
            return HidePriceMode::MODE_REMOVE;
        }

        return $mode;
    }

    /**
     * Return a configuration value
     *
     * @param string $key
     * @param null $defaultValue
     *
     * @return mixed|null
     */
    public function getModuleConfigValue(string $key, $defaultValue = null)
    {
        return $this->getConfigValue('GTM/settings/' . $key, $defaultValue);
    }

    /**
     * Return a price visibility configuration value
     *
     * @param string $key
     * @param null $defaultValue
     *
     * @return mixed|null
     */
    public function getModuleConfigValuePriceVisibility(string $key, $defaultValue = null)
    {
        return $this->getConfigValue('GTM/price_visibility/' . $key, $defaultValue);
    }

    public function getModuleConfigValueAdvanced(string $key, $defaultValue = null)
    {
        return $this->getConfigValue('GTM/advanced/' . $key, $defaultValue);
    }

    /**
     * Return a configuration value
     *
     * @param string $key
     * @param null $defaultValue
     *
     * @return mixed|null
     */
    public function getConfigValue(string $key, $defaultValue = null)
    {
        try {
            $value = $this->scopeConfig->getValue(
                $key,
                ScopeInterface::SCOPE_STORE,
                $this->storeManager->getStore()
            );
        } catch (NoSuchEntityException $e) {
            return $defaultValue;
        }

        if (empty($value)) {
            $value = $defaultValue;
        }

        return $value;
    }

    /**
     * Return a configuration value without treating "0" and other falsy values as absent
     *
     * @param string $key
     *
     * @return mixed|null
     */
    public function getRawConfigValue(string $key)
    {
        try {
            return $this->scopeConfig->getValue(
                $key,
                ScopeInterface::SCOPE_STORE,
                $this->storeManager->getStore()
            );
        } catch (NoSuchEntityException $e) {
            return null;
        }
    }

    public function getVersion(): string
    {
        return $this->version->get();
    }

    /**
     * Get webhook trigger mode configuration
     *
     * @return string
     */
    public function getWebhookTriggerMode(): string
    {
        return (string)$this->getModuleConfigValueAdvanced('webhook_trigger_mode', 'default');
    }

    /**
     * Get webhook trigger order state configuration
     *
     * @return string
     */
    public function getWebhookTriggerOrderState(): string
    {
        return (string)$this->getModuleConfigValueAdvanced('webhook_trigger_order_state', '');
    }

    /**
     * Check if webhook should be triggered based on order state
     *
     * @return bool
     */
    public function isWebhookTriggerOnOrderState(): bool
    {
        return $this->getWebhookTriggerMode() === 'on_order_state';
    }

    /**
     * The URL paths on which the purchase event that is queued when the order is placed may be pushed.
     *
     * The order is placed before the payment provider reports the result. Without this restriction the
     * queued purchase is pushed on whichever page comes next, also on the cart or checkout that a failed
     * payment returns to.
     *
     * @return string[]
     */
    public function getPurchaseAllowedPages(): array
    {
        $value = (string)$this->getModuleConfigValueAdvanced(
            'purchase_allowed_pages',
            self::DEFAULT_PURCHASE_ALLOWED_PAGES
        );

        $pages = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $value) ?: [])));

        return $pages ?: [self::DEFAULT_PURCHASE_ALLOWED_PAGES];
    }

    /**
     * @return bool
     */
    private function isDeveloperMode(): bool
    {
        return $this->appState->getMode() === AppState::MODE_DEVELOPER;
    }
}
