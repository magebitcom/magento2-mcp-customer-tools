<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCustomerTools\Model;

use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Shared id-or-email lookups for the customer-domain entities. Each method
 * enforces "exactly one identity form" — both-missing and both-present
 * raise {@see LocalizedException} so the tool layer reports `INVALID_PARAMS`.
 */
class EntityFinder
{
    /**
     * @param CustomerRepositoryInterface $customerRepository
     * @param AddressRepositoryInterface $addressRepository
     * @param GroupRepositoryInterface $groupRepository
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AddressRepositoryInterface $addressRepository,
        private readonly GroupRepositoryInterface $groupRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * `website_id` matters on email lookup when `customer/account_share/scope`
     * is per-website (Magento's default) and the same email lives on
     * multiple sites. Without it, an email that exists on more than one
     * website is rejected instead of silently resolving to the current one.
     *
     * @param array $args
     * @phpstan-param array<string, mixed> $args
     * @return CustomerInterface
     * @throws LocalizedException
     */
    public function customerFrom(array $args): CustomerInterface
    {
        $id = $this->pickNumeric($args, ['id', 'customer_id'], 1);
        $email = $this->pickString($args, ['email']);
        $this->requireOneOf($id, $email, 'id/customer_id', 'email');

        if ($id !== null) {
            try {
                return $this->customerRepository->getById($id);
            } catch (NoSuchEntityException $e) {
                throw new LocalizedException(__('Customer %1 not found.', $id), $e);
            }
        }

        $requestedWebsiteId = $this->pickNumeric($args, ['website_id'], 0);
        $websiteId = $this->websiteIdForEmail((string) $email, $requestedWebsiteId);
        if ($websiteId === null) {
            throw new LocalizedException(
                __('Customer with email "%1" not found in any website.', (string) $email)
            );
        }
        try {
            return $this->customerRepository->get((string) $email, $websiteId);
        } catch (NoSuchEntityException $e) {
            throw new LocalizedException(
                __('Customer with email "%1" not found in website %2.', (string) $email, $websiteId),
                $e
            );
        }
    }

    /**
     * Website to use for an email lookup. An explicit `$websiteId` is returned
     * as given, except 0 (the admin pseudo-website, which holds no customers),
     * which counts as omitted. Otherwise the customers with that email are
     * looked up across all websites: one match gives its website, no match gives null, and
     * several matches raise an error naming the websites so the caller picks.
     *
     * @param string $email
     * @param int|null $websiteId
     * @return int|null
     * @throws LocalizedException
     */
    public function websiteIdForEmail(string $email, ?int $websiteId): ?int
    {
        if ($websiteId !== null && $websiteId !== 0) {
            return $websiteId;
        }

        $criteria = $this->searchCriteriaBuilder->addFilter('email', $email)->create();
        $websiteIds = [];
        foreach ($this->customerRepository->getList($criteria)->getItems() as $customer) {
            $websiteIds[(int) $customer->getWebsiteId()] = true;
        }
        $websiteIds = array_keys($websiteIds);

        if (count($websiteIds) > 1) {
            throw new LocalizedException(
                __(
                    'Email "%1" exists on several websites (%2). Pass "website_id" to pick one.',
                    $email,
                    implode(', ', array_map($this->describeWebsite(...), $websiteIds))
                )
            );
        }
        return $websiteIds[0] ?? null;
    }

    /**
     * @param int $websiteId
     * @return string
     */
    private function describeWebsite(int $websiteId): string
    {
        try {
            return $websiteId . ' (' . $this->storeManager->getWebsite($websiteId)->getCode() . ')';
        } catch (LocalizedException) {
            return (string) $websiteId;
        }
    }

    /**
     * @param array $args
     * @phpstan-param array<string, mixed> $args
     * @return AddressInterface
     * @throws LocalizedException
     */
    public function addressFrom(array $args): AddressInterface
    {
        $id = $this->pickNumeric($args, ['id', 'address_id'], 1);
        if ($id === null) {
            throw new LocalizedException(__('Argument "id" or "address_id" is required.'));
        }
        try {
            return $this->addressRepository->getById($id);
        } catch (NoSuchEntityException $e) {
            throw new LocalizedException(__('Customer address %1 not found.', $id), $e);
        }
    }

    /**
     * @param array $args
     * @phpstan-param array<string, mixed> $args
     * @return GroupInterface
     * @throws LocalizedException
     */
    public function groupFrom(array $args): GroupInterface
    {
        $id = $this->pickNumeric($args, ['id', 'group_id'], 0);
        if ($id === null) {
            throw new LocalizedException(__('Argument "id" or "group_id" is required.'));
        }
        try {
            return $this->groupRepository->getById($id);
        } catch (NoSuchEntityException $e) {
            throw new LocalizedException(__('Customer group %1 not found.', $id), $e);
        }
    }

    /**
     * Pass `$minimum = 0` to admit the "NOT LOGGED IN" group and the
     * "no website binding" sentinel; default `1` rejects both.
     *
     * @param array $args
     * @phpstan-param array<string, mixed> $args
     * @param array $candidates
     * @phpstan-param array<int, string> $candidates
     * @param int $minimum
     * @return int|null
     */
    private function pickNumeric(array $args, array $candidates, int $minimum = 1): ?int
    {
        foreach ($candidates as $key) {
            if (!array_key_exists($key, $args)) {
                continue;
            }
            $value = $args[$key];
            if (is_int($value) && $value >= $minimum) {
                return $value;
            }
            if (is_string($value) && ctype_digit($value) && (int) $value >= $minimum) {
                return (int) $value;
            }
        }
        return null;
    }

    /**
     * @param array $args
     * @phpstan-param array<string, mixed> $args
     * @param array $candidates
     * @phpstan-param array<int, string> $candidates
     * @return string|null
     */
    private function pickString(array $args, array $candidates): ?string
    {
        foreach ($candidates as $key) {
            if (!array_key_exists($key, $args)) {
                continue;
            }
            $value = $args[$key];
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }
        return null;
    }

    /**
     * @param int|null $id
     * @param string|null $email
     * @param string $idLabel
     * @param string $emailLabel
     * @return void
     * @throws LocalizedException
     */
    private function requireOneOf(
        ?int $id,
        ?string $email,
        string $idLabel,
        string $emailLabel
    ): void {
        if ($id === null && $email === null) {
            throw new LocalizedException(
                __('One of "%1" or "%2" is required.', $idLabel, $emailLabel)
            );
        }
        if ($id !== null && $email !== null) {
            throw new LocalizedException(
                __('Provide either "%1" or "%2", not both.', $idLabel, $emailLabel)
            );
        }
    }
}
