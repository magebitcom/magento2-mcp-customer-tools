<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCustomerTools\Test\Unit\Model;

use Magebit\McpCustomerTools\Model\EntityFinder;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Api\Data\CustomerSearchResultsInterface;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class EntityFinderTest extends TestCase
{
    private CustomerRepositoryInterface&MockObject $customerRepository;
    private StoreManagerInterface&MockObject $storeManager;
    private EntityFinder $finder;

    protected function setUp(): void
    {
        $this->customerRepository = $this->createMock(CustomerRepositoryInterface::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);

        $criteria = $this->createMock(SearchCriteriaInterface::class);
        $builder = $this->createMock(SearchCriteriaBuilder::class);
        $builder->method('addFilter')->willReturnSelf();
        $builder->method('create')->willReturn($criteria);

        $this->finder = new EntityFinder(
            $this->customerRepository,
            $this->createMock(AddressRepositoryInterface::class),
            $this->createMock(GroupRepositoryInterface::class),
            $builder,
            $this->storeManager
        );
    }

    public function testEmailOnTwoWebsitesWithoutWebsiteIdIsRejectedAndNamesBothWebsites(): void
    {
        $this->customerListsWebsites([1, 2]);
        $this->storeManager->method('getWebsite')->willReturnCallback(
            function (int $id): WebsiteInterface {
                $website = $this->createMock(WebsiteInterface::class);
                $website->method('getCode')->willReturn($id === 1 ? 'interior' : 'decorum');
                return $website;
            }
        );
        $this->customerRepository->expects($this->never())->method('get');

        try {
            $this->finder->customerFrom(['email' => 'a@example.com']);
            $this->fail('Expected an ambiguity error.');
        } catch (LocalizedException $e) {
            $this->assertStringContainsString('1 (interior)', $e->getMessage());
            $this->assertStringContainsString('2 (decorum)', $e->getMessage());
            $this->assertStringContainsString('website_id', $e->getMessage());
        }
    }

    public function testSingleMatchUsesThatWebsite(): void
    {
        $this->customerListsWebsites([2]);
        $customer = $this->createMock(CustomerInterface::class);
        $this->customerRepository->expects($this->once())
            ->method('get')
            ->with('a@example.com', 2)
            ->willReturn($customer);

        $this->assertSame($customer, $this->finder->customerFrom(['email' => 'a@example.com']));
    }

    public function testNoMatchIsAnError(): void
    {
        $this->customerListsWebsites([]);
        $this->customerRepository->expects($this->never())->method('get');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('not found');
        $this->finder->customerFrom(['email' => 'a@example.com']);
    }

    public function testExplicitWebsiteIdSkipsTheCrossWebsiteSearch(): void
    {
        $this->customerRepository->expects($this->never())->method('getList');
        $customer = $this->createMock(CustomerInterface::class);
        $this->customerRepository->expects($this->once())
            ->method('get')
            ->with('a@example.com', 1)
            ->willReturn($customer);

        $this->assertSame($customer, $this->finder->customerFrom(['email' => 'a@example.com', 'website_id' => 1]));
    }

    public function testWebsiteIdZeroIsTreatedLikeOmitted(): void
    {
        $this->customerListsWebsites([2]);

        $this->assertSame(2, $this->finder->websiteIdForEmail('a@example.com', 0));
    }

    public function testWebsiteIdZeroOnCustomerFromSearchesAcrossWebsites(): void
    {
        $this->customerListsWebsites([2]);
        $customer = $this->createMock(CustomerInterface::class);
        $this->customerRepository->expects($this->once())
            ->method('get')
            ->with('a@example.com', 2)
            ->willReturn($customer);

        $this->assertSame($customer, $this->finder->customerFrom(['email' => 'a@example.com', 'website_id' => 0]));
    }

    public function testWebsiteIdForEmailReturnsNullWhenUnknown(): void
    {
        $this->customerListsWebsites([]);

        $this->assertNull($this->finder->websiteIdForEmail('a@example.com', null));
    }

    /**
     * @param int[] $websiteIds
     */
    private function customerListsWebsites(array $websiteIds): void
    {
        $items = [];
        foreach ($websiteIds as $websiteId) {
            $customer = $this->createMock(CustomerInterface::class);
            $customer->method('getWebsiteId')->willReturn($websiteId);
            $items[] = $customer;
        }
        $results = $this->createMock(CustomerSearchResultsInterface::class);
        $results->method('getItems')->willReturn($items);
        $this->customerRepository->method('getList')->willReturn($results);
    }
}
