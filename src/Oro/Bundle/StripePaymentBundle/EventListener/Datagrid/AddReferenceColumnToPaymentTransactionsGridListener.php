<?php

declare(strict_types=1);

namespace Oro\Bundle\StripePaymentBundle\EventListener\Datagrid;

use Doctrine\Persistence\ManagerRegistry;
use Oro\Bundle\DataGridBundle\Event\BuildBefore;
use Oro\Bundle\IntegrationBundle\Generator\Prefixed\PrefixedIntegrationIdentifierGenerator;
use Oro\Bundle\PaymentBundle\Entity\PaymentTransaction;

/**
 * Adds the "Reference" column to the payment transactions grid of an entity (e.g. an order or an invoice)
 * when the entity is paid with the Stripe Payment Element payment method.
 */
final class AddReferenceColumnToPaymentTransactionsGridListener
{
    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly string $paymentMethodPrefix,
        private readonly string $entityClass,
        private readonly string $entityIdParameterName
    ) {
    }

    public function onBuildBefore(BuildBefore $event): void
    {
        $entityId = (int)$event->getDatagrid()->getParameters()->get($this->entityIdParameterName);
        if (!$entityId || !$this->isPaidWithStripePaymentElement($entityId)) {
            return;
        }

        $event->getConfig()->addColumn(
            'reference',
            ['label' => 'oro.payment.paymenttransaction.reference.label'],
            'payment_transaction.reference'
        );
    }

    private function isPaidWithStripePaymentElement(int $entityId): bool
    {
        $paymentMethods = $this->doctrine->getRepository(PaymentTransaction::class)
            ->getPaymentMethods($this->entityClass, [$entityId]);

        foreach ($paymentMethods[$entityId] ?? [] as $paymentMethod) {
            [$paymentMethodType] = PrefixedIntegrationIdentifierGenerator::parseIdentifier($paymentMethod);
            if ($paymentMethodType === $this->paymentMethodPrefix) {
                return true;
            }
        }

        return false;
    }
}
