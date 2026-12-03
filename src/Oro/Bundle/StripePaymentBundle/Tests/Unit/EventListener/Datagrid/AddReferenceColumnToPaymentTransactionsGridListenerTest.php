<?php

declare(strict_types=1);

namespace Oro\Bundle\StripePaymentBundle\Tests\Unit\EventListener\Datagrid;

use Doctrine\Persistence\ManagerRegistry;
use Oro\Bundle\DataGridBundle\Datagrid\Common\DatagridConfiguration;
use Oro\Bundle\DataGridBundle\Datagrid\DatagridInterface;
use Oro\Bundle\DataGridBundle\Datagrid\ParameterBag;
use Oro\Bundle\DataGridBundle\Event\BuildBefore;
use Oro\Bundle\OrderBundle\Entity\Order;
use Oro\Bundle\PaymentBundle\Entity\PaymentTransaction;
use Oro\Bundle\PaymentBundle\Entity\Repository\PaymentTransactionRepository;
use Oro\Bundle\StripePaymentBundle\EventListener\Datagrid\AddReferenceColumnToPaymentTransactionsGridListener;
use Oro\Bundle\StripePaymentBundle\Integration\StripePaymentElement\StripePaymentElementIntegrationChannelType;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class AddReferenceColumnToPaymentTransactionsGridListenerTest extends TestCase
{
    private const int ORDER_ID = 42;

    private ManagerRegistry&MockObject $doctrine;
    private AddReferenceColumnToPaymentTransactionsGridListener $listener;

    #[\Override]
    protected function setUp(): void
    {
        $this->doctrine = $this->createMock(ManagerRegistry::class);

        $this->listener = new AddReferenceColumnToPaymentTransactionsGridListener(
            $this->doctrine,
            StripePaymentElementIntegrationChannelType::TYPE,
            Order::class,
            'order_id'
        );
    }

    /**
     * @dataProvider paymentMethodsDataProvider
     */
    public function testOnBuildBefore(array $paymentMethods, bool $expectedColumn): void
    {
        $repository = $this->createMock(PaymentTransactionRepository::class);
        $repository->expects(self::once())
            ->method('getPaymentMethods')
            ->with(Order::class, [self::ORDER_ID])
            ->willReturn($paymentMethods);
        $this->doctrine->expects(self::once())
            ->method('getRepository')
            ->with(PaymentTransaction::class)
            ->willReturn($repository);

        $config = $this->createConfig();
        $this->listener->onBuildBefore($this->createEvent(['order_id' => (string)self::ORDER_ID], $config));

        if ($expectedColumn) {
            self::assertSame(
                ['label' => 'oro.payment.paymenttransaction.reference.label'],
                $config->offsetGetByPath('[columns][reference]')
            );
            self::assertSame(
                ['payment_transaction.id', 'payment_transaction.reference'],
                $config->getOrmQuery()->getSelect()
            );
        } else {
            self::assertEquals($this->createConfig()->toArray(), $config->toArray());
        }
    }

    public function paymentMethodsDataProvider(): array
    {
        return [
            'stripe payment element' => [
                'paymentMethods' => [self::ORDER_ID => ['stripe_payment_element_7']],
                'expectedColumn' => true,
            ],
            'stripe payment element among other methods' => [
                'paymentMethods' => [self::ORDER_ID => ['payment_term_1', 'stripe_payment_element_7']],
                'expectedColumn' => true,
            ],
            'no payment transactions' => [
                'paymentMethods' => [],
                'expectedColumn' => false,
            ],
            'other payment methods only' => [
                'paymentMethods' => [self::ORDER_ID => ['payment_term_1', 'money_order_2']],
                'expectedColumn' => false,
            ],
            'payment method with a similar prefix' => [
                'paymentMethods' => [self::ORDER_ID => ['stripe_payment_element_legacy_3']],
                'expectedColumn' => false,
            ],
        ];
    }

    /**
     * @dataProvider withoutEntityIdDataProvider
     */
    public function testOnBuildBeforeWithoutEntityId(array $parameters): void
    {
        $this->doctrine->expects(self::never())
            ->method('getRepository');

        $config = $this->createConfig();
        $this->listener->onBuildBefore($this->createEvent($parameters, $config));

        self::assertEquals($this->createConfig()->toArray(), $config->toArray());
    }

    public function withoutEntityIdDataProvider(): array
    {
        return [
            'no parameters' => [[]],
            'id of another entity' => [['invoice_id' => (string)self::ORDER_ID]],
        ];
    }

    public function testOnBuildBeforeWhenReferenceColumnAlreadyAdded(): void
    {
        $this->doctrine->expects(self::never())
            ->method('getRepository');

        $config = $this->createConfig();
        $config->addColumn(
            'reference',
            ['label' => 'oro.payment.paymenttransaction.reference.label'],
            'payment_transaction.reference'
        );
        $expectedConfig = $config->toArray();
        $this->listener->onBuildBefore($this->createEvent(['order_id' => self::ORDER_ID], $config));

        self::assertEquals($expectedConfig, $config->toArray());
    }

    private function createConfig(): DatagridConfiguration
    {
        return DatagridConfiguration::create([
            'source' => [
                'type' => 'orm',
                'query' => [
                    'select' => ['payment_transaction.id'],
                    'from' => [['table' => PaymentTransaction::class, 'alias' => 'payment_transaction']],
                ],
            ],
        ]);
    }

    private function createEvent(array $parameters, DatagridConfiguration $config): BuildBefore
    {
        $datagrid = $this->createMock(DatagridInterface::class);
        $datagrid->expects(self::any())
            ->method('getParameters')
            ->willReturn(new ParameterBag($parameters));

        return new BuildBefore($datagrid, $config);
    }
}
