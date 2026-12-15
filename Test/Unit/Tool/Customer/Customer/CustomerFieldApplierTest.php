<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCustomerTools\Test\Unit\Tool\Customer\Customer;

use Magebit\McpCustomerTools\Tool\Customer\Customer\CustomerFieldApplier;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\GroupInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CustomerFieldApplierTest extends TestCase
{
    private StoreManagerInterface&MockObject $storeManager;
    private CustomerFieldApplier $applier;

    protected function setUp(): void
    {
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->applier = new CustomerFieldApplier($this->storeManager);
    }

    public function testStoreFromAnotherWebsiteIsRejected(): void
    {
        $this->storesBelongTo([4 => 2]);
        $customer = $this->customer(websiteId: 1, storeId: 4);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The store view is not in the associated website.');
        $this->applier->alignStoreWithWebsite($customer, ['store_id']);
    }

    public function testStoreAndWebsiteGivenTogetherMustMatch(): void
    {
        $this->storesBelongTo([3 => 1]);
        $customer = $this->customer(websiteId: 2, storeId: 3);

        $this->expectException(LocalizedException::class);
        $this->applier->alignStoreWithWebsite($customer, ['website_id', 'store_id']);
    }

    public function testMatchingStoreIsAccepted(): void
    {
        $this->storesBelongTo([4 => 2]);
        $customer = $this->customer(websiteId: 2, storeId: 4);
        $customer->expects($this->never())->method('setStoreId');

        $this->applier->alignStoreWithWebsite($customer, ['website_id', 'store_id']);
    }

    public function testUnknownStoreIsRejected(): void
    {
        $this->storeManager->method('getStore')->willThrowException(new NoSuchEntityException());
        $customer = $this->customer(websiteId: 1, storeId: 99);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('does not exist');
        $this->applier->alignStoreWithWebsite($customer, ['store_id']);
    }

    public function testMovingToAnotherWebsiteSelectsItsDefaultStoreView(): void
    {
        $this->storesBelongTo([1 => 1]);
        $this->websiteDefaultStore(websiteId: 2, groupId: 20, storeId: 3);
        $customer = $this->customer(websiteId: 2, storeId: 1);
        $customer->expects($this->once())->method('setStoreId')->with(3);

        $this->applier->alignStoreWithWebsite($customer, ['website_id']);
    }

    public function testMovingKeepsAStoreViewThatAlreadyBelongsToTheWebsite(): void
    {
        $this->storesBelongTo([4 => 2]);
        $customer = $this->customer(websiteId: 2, storeId: 4);
        $customer->expects($this->never())->method('setStoreId');

        $this->applier->alignStoreWithWebsite($customer, ['website_id']);
    }

    public function testNothingHappensWhenNeitherFieldWasWritten(): void
    {
        $this->storeManager->expects($this->never())->method('getStore');
        $customer = $this->customer(websiteId: 1, storeId: 4);
        $customer->expects($this->never())->method('setStoreId');

        $this->applier->alignStoreWithWebsite($customer, ['firstname']);
    }

    public function testUnknownWebsiteIsRejected(): void
    {
        $this->storesBelongTo([]);
        $this->storeManager->method('getWebsite')->willThrowException(new NoSuchEntityException());
        $customer = $this->customer(websiteId: 77, storeId: 1);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Website 77 does not exist.');
        $this->applier->alignStoreWithWebsite($customer, ['website_id']);
    }

    private function customer(int $websiteId, int $storeId): CustomerInterface&MockObject
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getWebsiteId')->willReturn($websiteId);
        $customer->method('getStoreId')->willReturn($storeId);
        return $customer;
    }

    /**
     * @param array<int, int> $storeToWebsite
     */
    private function storesBelongTo(array $storeToWebsite): void
    {
        $this->storeManager->method('getStore')->willReturnCallback(
            function (int $storeId) use ($storeToWebsite): StoreInterface {
                if (!isset($storeToWebsite[$storeId])) {
                    throw new NoSuchEntityException();
                }
                $store = $this->createMock(StoreInterface::class);
                $store->method('getWebsiteId')->willReturn($storeToWebsite[$storeId]);
                return $store;
            }
        );
    }

    private function websiteDefaultStore(int $websiteId, int $groupId, int $storeId): void
    {
        $website = $this->createMock(WebsiteInterface::class);
        $website->method('getDefaultGroupId')->willReturn((string) $groupId);
        $group = $this->createMock(GroupInterface::class);
        $group->method('getDefaultStoreId')->willReturn($storeId);
        $this->storeManager->method('getWebsite')->with($websiteId)->willReturn($website);
        $this->storeManager->method('getGroup')->with((string) $groupId)->willReturn($group);
    }
}
