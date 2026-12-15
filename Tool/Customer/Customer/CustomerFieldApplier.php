<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCustomerTools\Tool\Customer\Customer;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

class CustomerFieldApplier
{
    /**
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Returns the keys actually written so the caller can log a truthful
     * audit summary — type-mismatched values are silently dropped here.
     *
     * @param CustomerInterface $customer
     * @param array $args
     * @phpstan-param array<string, mixed> $args
     * @return string[]
     * @phpstan-return array<int, string>
     */
    public function applyOptional(CustomerInterface $customer, array $args): array
    {
        $written = [];

        if (array_key_exists('email', $args) && is_string($args['email'])) {
            $customer->setEmail($args['email']);
            $written[] = 'email';
        }
        if (array_key_exists('firstname', $args) && is_string($args['firstname'])) {
            $customer->setFirstname($args['firstname']);
            $written[] = 'firstname';
        }
        if (array_key_exists('lastname', $args) && is_string($args['lastname'])) {
            $customer->setLastname($args['lastname']);
            $written[] = 'lastname';
        }
        if (array_key_exists('middlename', $args) && is_string($args['middlename'])) {
            $customer->setMiddlename($args['middlename']);
            $written[] = 'middlename';
        }
        if (array_key_exists('prefix', $args) && is_string($args['prefix'])) {
            $customer->setPrefix($args['prefix']);
            $written[] = 'prefix';
        }
        if (array_key_exists('suffix', $args) && is_string($args['suffix'])) {
            $customer->setSuffix($args['suffix']);
            $written[] = 'suffix';
        }
        if (array_key_exists('dob', $args) && is_string($args['dob'])) {
            $customer->setDob($args['dob']);
            $written[] = 'dob';
        }
        if (array_key_exists('gender', $args) && is_numeric($args['gender'])) {
            $customer->setGender((int) $args['gender']);
            $written[] = 'gender';
        }
        if (array_key_exists('taxvat', $args) && is_string($args['taxvat'])) {
            $customer->setTaxvat($args['taxvat']);
            $written[] = 'taxvat';
        }
        if (array_key_exists('group_id', $args) && is_numeric($args['group_id'])) {
            $customer->setGroupId((int) $args['group_id']);
            $written[] = 'group_id';
        }
        if (array_key_exists('website_id', $args) && is_numeric($args['website_id'])) {
            $customer->setWebsiteId((int) $args['website_id']);
            $written[] = 'website_id';
        }
        if (array_key_exists('store_id', $args) && is_numeric($args['store_id'])) {
            $customer->setStoreId((int) $args['store_id']);
            $written[] = 'store_id';
        }
        if (array_key_exists('created_in', $args) && is_string($args['created_in'])) {
            $customer->setCreatedIn($args['created_in']);
            $written[] = 'created_in';
        }

        return $written;
    }

    /**
     * Repository saves do not check that the store view belongs to the
     * website, unlike account creation. Call after {@see applyOptional()} on
     * an existing customer: a store view given on its own, or together with a
     * website, must belong to the customer's website, and a website given on
     * its own gets that website's default store view unless the current store
     * view already belongs to it.
     *
     * @param CustomerInterface $customer
     * @param string[] $written keys returned by {@see applyOptional()}
     * @phpstan-param array<int, string> $written
     * @return void
     * @throws LocalizedException
     */
    public function alignStoreWithWebsite(CustomerInterface $customer, array $written): void
    {
        $websiteWritten = in_array('website_id', $written, true);
        $storeWritten = in_array('store_id', $written, true);
        if (!$websiteWritten && !$storeWritten) {
            return;
        }

        $websiteId = (int) $customer->getWebsiteId();
        if ($storeWritten) {
            $this->assertStoreBelongsToWebsite((int) $customer->getStoreId(), $websiteId);
            return;
        }

        $currentStoreId = (int) $customer->getStoreId();
        if ($currentStoreId > 0 && $this->storeWebsiteId($currentStoreId) === $websiteId) {
            return;
        }

        try {
            $website = $this->storeManager->getWebsite($websiteId);
            $defaultStoreId = (int) $this->storeManager->getGroup((string) $website->getDefaultGroupId())
                ->getDefaultStoreId();
        } catch (NoSuchEntityException $e) {
            throw new LocalizedException(__('Website %1 does not exist.', $websiteId), $e);
        }
        if ($defaultStoreId === 0) {
            throw new LocalizedException(__('Website %1 has no default store view.', $websiteId));
        }
        $customer->setStoreId($defaultStoreId);
    }

    /**
     * @param int $storeId
     * @param int $websiteId
     * @return void
     * @throws LocalizedException
     */
    private function assertStoreBelongsToWebsite(int $storeId, int $websiteId): void
    {
        $storeWebsiteId = $this->storeWebsiteId($storeId);
        if ($storeWebsiteId === null) {
            throw new LocalizedException(__('Store view %1 does not exist.', $storeId));
        }
        if ($storeWebsiteId !== $websiteId) {
            throw new LocalizedException(__('The store view is not in the associated website.'));
        }
    }

    /**
     * Returns null for a store view that does not exist.
     *
     * @param int $storeId
     * @return int|null
     */
    private function storeWebsiteId(int $storeId): ?int
    {
        try {
            return (int) $this->storeManager->getStore($storeId)->getWebsiteId();
        } catch (NoSuchEntityException) {
            return null;
        }
    }
}
