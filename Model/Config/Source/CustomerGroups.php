<?php declare(strict_types=1);

namespace Tagging\GTM\Model\Config\Source;

use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderFactory;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * All customer groups, including the "NOT LOGGED IN" group that Magento assigns to guests.
 *
 * Magento\Customer\Model\Config\Source\Group\Multiselect is not used here on purpose: the guest
 * group is the most important option for this setting and that source model filters it out.
 */
class CustomerGroups implements OptionSourceInterface
{
    private GroupRepositoryInterface $groupRepository;
    private SearchCriteriaBuilder $searchCriteriaBuilder;
    private SortOrderFactory $sortOrderFactory;

    /**
     * @param GroupRepositoryInterface $groupRepository
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param SortOrderFactory $sortOrderFactory
     */
    public function __construct(
        GroupRepositoryInterface $groupRepository,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        SortOrderFactory $sortOrderFactory
    ) {
        $this->groupRepository = $groupRepository;
        $this->searchCriteriaBuilder = $searchCriteriaBuilder;
        $this->sortOrderFactory = $sortOrderFactory;
    }

    /**
     * {@inheritdoc}
     */
    public function toOptionArray(): array
    {
        try {
            $this->searchCriteriaBuilder->addSortOrder($this->createSortOrder());
            $searchCriteria = $this->searchCriteriaBuilder->create();

            $customerGroups = $this->groupRepository->getList($searchCriteria)->getItems();
        } catch (LocalizedException $localizedException) {
            return [];
        }

        $options = [];
        foreach ($customerGroups as $customerGroup) {
            $options[] = [
                'value' => (string)$customerGroup->getId(),
                'label' => $customerGroup->getCode()
            ];
        }

        return $options;
    }

    /**
     * Order the groups by id, so NOT LOGGED IN (0) comes first.
     *
     * The field and the direction are set through the setters rather than passed to the factory:
     * SortOrder's only constructor parameter is $data, and the object manager matches a factory's
     * arguments to constructor parameters by name, so create(['field' => ..., 'direction' => ...])
     * matches nothing and silently yields a SortOrder with no field and no direction.
     *
     * @return SortOrder
     * @throws LocalizedException
     */
    private function createSortOrder(): SortOrder
    {
        /** @var SortOrder $sortOrder */
        $sortOrder = $this->sortOrderFactory->create();
        $sortOrder->setField('customer_group_id');
        $sortOrder->setDirection(SortOrder::SORT_ASC);

        return $sortOrder;
    }
}
