<?php
/**
 * @author    Magebit <info@magebit.com>
 * @copyright Copyright (c) Magebit, Ltd. (https://magebit.com)
 * @license   MIT
 */
declare(strict_types=1);

namespace Magebit\McpCustomerTools\Test\Unit\Tool\Customer\Account;

use Magebit\Mcp\Api\ToolResultInterface;
use Magebit\McpCustomerTools\Model\EntityFinder;
use Magebit\McpCustomerTools\Tool\Customer\Account\ConfirmationStatus;
use Magebit\McpCustomerTools\Tool\Customer\Account\ResendConfirmation;
use Magebit\McpCustomerTools\Tool\Customer\Account\ResetPassword;
use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AccountToolsTest extends TestCase
{
    private EntityFinder&MockObject $finder;
    private AccountManagementInterface&MockObject $accountManagement;

    protected function setUp(): void
    {
        $this->finder = $this->createMock(EntityFinder::class);
        $this->accountManagement = $this->createMock(AccountManagementInterface::class);
    }

    public function testConfirmationStatusForUnknownCustomerIsAnError(): void
    {
        $this->finder->method('customerFrom')->willThrowException(new LocalizedException(__('Customer 9 not found.')));
        $this->accountManagement->expects($this->never())->method('getConfirmationStatus');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Customer 9 not found.');
        (new ConfirmationStatus($this->finder, $this->accountManagement))->execute(['id' => 9]);
    }

    public function testConfirmationStatusWithoutIdOrEmailIsAnError(): void
    {
        $this->finder->method('customerFrom')
            ->willThrowException(new LocalizedException(__('One of "id/customer_id" or "email" is required.')));

        $this->expectException(LocalizedException::class);
        (new ConfirmationStatus($this->finder, $this->accountManagement))->execute([]);
    }

    public function testConfirmationStatusReturnsTheRealStatus(): void
    {
        $customer = $this->createMock(CustomerInterface::class);
        $customer->method('getId')->willReturn(7);
        $customer->method('getEmail')->willReturn('a@example.com');
        $this->finder->method('customerFrom')->willReturn($customer);
        $this->accountManagement->method('getConfirmationStatus')->with(7)
            ->willReturn(AccountManagementInterface::ACCOUNT_CONFIRMED);

        $payload = $this->payload((new ConfirmationStatus($this->finder, $this->accountManagement))
            ->execute(['id' => 7]));

        $this->assertSame(
            ['id' => 7, 'email' => 'a@example.com', 'status' => AccountManagementInterface::ACCOUNT_CONFIRMED],
            $payload
        );
    }

    public function testResendConfirmationReportsTheRealResult(): void
    {
        $this->finder->method('websiteIdForEmail')->with('a@example.com', null)->willReturn(1);
        $this->accountManagement->expects($this->once())->method('resendConfirmation')
            ->with('a@example.com', 1)->willReturn(true);

        $payload = $this->payload((new ResendConfirmation($this->finder, $this->accountManagement))
            ->execute(['email' => 'a@example.com']));

        $this->assertSame(
            ['sent' => true, 'customer_found' => true, 'email' => 'a@example.com', 'website_id' => 1],
            $payload
        );
    }

    public function testResendConfirmationForAMailThatCouldNotBeSentIsNotReportedAsSent(): void
    {
        $this->finder->method('websiteIdForEmail')->willReturn(1);
        $this->accountManagement->method('resendConfirmation')->willReturn(false);

        $payload = $this->payload((new ResendConfirmation($this->finder, $this->accountManagement))
            ->execute(['email' => 'a@example.com']));

        $this->assertFalse($payload['sent']);
        $this->assertTrue($payload['customer_found']);
    }

    public function testResendConfirmationForUnknownEmailIsNotSent(): void
    {
        $this->finder->method('websiteIdForEmail')->willReturn(null);
        $this->accountManagement->expects($this->never())->method('resendConfirmation');

        $payload = $this->payload((new ResendConfirmation($this->finder, $this->accountManagement))
            ->execute(['email' => 'x@example.com']));

        $this->assertFalse($payload['sent']);
        $this->assertFalse($payload['customer_found']);
        $this->assertNull($payload['website_id']);
    }

    public function testResendConfirmationWithExplicitWebsiteAndNoCustomerIsNotSent(): void
    {
        $this->finder->method('websiteIdForEmail')->with('x@example.com', 2)->willReturn(2);
        $this->accountManagement->method('resendConfirmation')->willThrowException(new NoSuchEntityException());

        $payload = $this->payload((new ResendConfirmation($this->finder, $this->accountManagement))
            ->execute(['email' => 'x@example.com', 'website_id' => 2]));

        $this->assertFalse($payload['sent']);
        $this->assertFalse($payload['customer_found']);
        $this->assertSame(2, $payload['website_id']);
    }

    public function testResendConfirmationDoesNotTurnAnOmittedWebsiteIntoZero(): void
    {
        $this->finder->expects($this->once())->method('websiteIdForEmail')->with('a@example.com', null)
            ->willReturn(1);
        $this->accountManagement->method('resendConfirmation')->with('a@example.com', 1)->willReturn(true);

        (new ResendConfirmation($this->finder, $this->accountManagement))->execute(['email' => 'a@example.com']);
    }

    public function testResetPasswordReportsTheRealResult(): void
    {
        $this->finder->method('websiteIdForEmail')->with('a@example.com', null)->willReturn(2);
        $this->accountManagement->expects($this->once())->method('initiatePasswordReset')
            ->with('a@example.com', $this->anything(), 2)->willReturn(true);

        $payload = $this->payload((new ResetPassword($this->finder, $this->accountManagement))
            ->execute(['email' => 'a@example.com']));

        $this->assertSame(
            ['initiated' => true, 'customer_found' => true, 'email' => 'a@example.com', 'website_id' => 2],
            $payload
        );
    }

    public function testResetPasswordForUnknownEmailIsNotInitiated(): void
    {
        $this->finder->method('websiteIdForEmail')->willReturn(null);
        $this->accountManagement->expects($this->never())->method('initiatePasswordReset');

        $payload = $this->payload((new ResetPassword($this->finder, $this->accountManagement))
            ->execute(['email' => 'x@example.com']));

        $this->assertFalse($payload['initiated']);
        $this->assertFalse($payload['customer_found']);
    }

    public function testResetPasswordWhenMailFailsIsNotReportedAsInitiated(): void
    {
        $this->finder->method('websiteIdForEmail')->willReturn(1);
        $this->accountManagement->method('initiatePasswordReset')->willReturn(false);

        $payload = $this->payload((new ResetPassword($this->finder, $this->accountManagement))
            ->execute(['email' => 'a@example.com']));

        $this->assertFalse($payload['initiated']);
        $this->assertTrue($payload['customer_found']);
    }

    public function testResetPasswordPropagatesAnAmbiguousEmailError(): void
    {
        $this->finder->method('websiteIdForEmail')
            ->willThrowException(new LocalizedException(__('Email exists on several websites.')));

        $this->expectException(LocalizedException::class);
        (new ResetPassword($this->finder, $this->accountManagement))->execute(['email' => 'a@example.com']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ToolResultInterface $result): array
    {
        $text = $result->getContent()[0]['text'] ?? null;
        $this->assertIsString($text);
        $decoded = json_decode($text, true);
        $this->assertIsArray($decoded);
        return $decoded;
    }
}
