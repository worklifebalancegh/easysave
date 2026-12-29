<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AdminPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
     public function run(): void
     {
         app(PermissionRegistrar::class)->forgetCachedPermissions();

         $permissions = [
             'admin.dashboard.view',
             'customers.view',
             'customers.approve',
             'customers.reject',
             'kyc.view',
             'kyc.review',
             'kyc.documents.view',
             'audit-logs.view',
             'savings-products.view',
              'savings-products.manage',
              'savings-agreements.manage',
              'savings-challenges.view',
              'savings-challenges.activate',
              'savings-challenges.reject',
              'payments.view',
              'payments.approve',
              'payments.reject',
              'payment-destinations.manage',
              'ledger.view',
              'payment-destinations.view',
              'payment-destinations.create',
              'payment-destinations.verify',
              'payment-destinations.activate',
              'wallet-statements.manage',
              'wallet-transactions.view',
              'wallet-transactions.record',
              'wallet-transactions.verify',
              'payments.reconcile',
              'wallet-statements.view',
              'finance.dashboard.view',
              'finance.ledger.view',
              'finance.customer-balances.view',
              'finance.reconciliation.view',
              'finance.reconciliation.run',
              'finance.exceptions.investigate',
              'finance.exceptions.resolve',
              'finance.reports.view',
              'finance.reports.export',
              'finance.journals.reverse',
              'finance.withdrawals.review',
              'finance.withdrawals.approve',
              'finance.withdrawals.settle',
              'finance.external-accounts.view',
              'finance.external-accounts.create',
              'finance.external-accounts.verify',

              'finance.statements.view',
              'finance.statements.import',
              'finance.statements.verify',
              'finance.statements.download',

              'finance.external-matches.view',
              'finance.external-matches.create',
              'finance.external-matches.verify',

              'finance.external-reconciliation.view',
              'finance.external-reconciliation.run',
              'finance.external-reconciliation.export',

              'finance.settlements.create',
              'finance.settlements.approve',

              'finance.provider-fees.create',
              'finance.provider-fees.approve',

              'profile-corrections.view',
              'profile-corrections.review',

              'customer-beneficiaries.view',

              'customer-payout-accounts.view',
              'customer-payout-accounts.verify',

              'customers.suspend',
              'customers.reinstate',
              'customers.history.view',

              'savings-maturity.view',
              'savings-maturity.record',
              'savings-maturity.confirm',

              'savings-challenges.complete',

              // 'savings-payouts.view',
              // 'savings-payouts.review',
              // 'savings-payouts.approve',
              // 'savings-payouts.exceptions.manage',
              // 'savings-payouts.process',
              // 'savings-payouts.settle',


         ];

         $createdPermissions = [];

         foreach ($permissions as $permission) {
             $createdPermissions[] = Permission::findOrCreate($permission, 'web');
         }

         // Clear cache again so the newly created permissions are recognized
         app(PermissionRegistrar::class)->forgetCachedPermissions();

         $admin = Role::findOrCreate('admin', 'web');

         // Sync using the actual model instances instead of string names
         $admin->givePermissionTo($createdPermissions);
     }

}
