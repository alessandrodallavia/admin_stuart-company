<?php

use App\Http\Controllers\Admin\AdminUserController as AdminAdminUserController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\CrmCalculatorSlotController;
use App\Http\Controllers\Admin\CrmCatalogController as AdminCrmCatalogController;
use App\Http\Controllers\Admin\CrmCatalogDirectoryController;
use App\Http\Controllers\Admin\CrmProductMockupController;
use App\Http\Controllers\Admin\CrmProductCategoryController;
use App\Http\Controllers\Admin\CrmProductPersonalizationController;
use App\Http\Controllers\Admin\CheckoutOrderController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DocumentController as AdminDocumentController;
use App\Http\Controllers\Admin\EmailController as AdminEmailController;
use App\Http\Controllers\Admin\HoodieQuoteController as AdminHoodieQuoteController;
use App\Http\Controllers\Admin\LeadController as AdminLeadController;
use App\Http\Controllers\Admin\LeadSalesSheetController as AdminLeadSalesSheetController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\ShipmentController as AdminShipmentController;
use App\Http\Controllers\Admin\TrainingController as AdminTrainingController;
use App\Http\Controllers\Admin\WhatsappConversationController as AdminWhatsappConversationController;
use Illuminate\Support\Facades\Route;

Route::name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->name('login.store');

    Route::middleware('admin.auth')->group(function () {
        Route::get('/training', [AdminTrainingController::class, 'index'])->name('training.index');
        Route::post('/training/toggle', [AdminTrainingController::class, 'toggle'])->name('training.toggle');
        Route::post('/training/scenarios', [AdminTrainingController::class, 'createScenario'])->name('training.scenarios.store');
        Route::post('/training/leads/{lead}/reply', [AdminTrainingController::class, 'customerReply'])->name('training.leads.reply');
        Route::post('/training/leads/{lead}/complete-payment', [AdminTrainingController::class, 'completePayment'])->name('training.leads.complete-payment');
        Route::delete('/training/reset', [AdminTrainingController::class, 'reset'])->name('training.reset');

        Route::middleware('admin.training.blocked')->group(function () {
            Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('notifications.index');
            Route::patch('/notifications/read-all', [AdminNotificationController::class, 'markAllRead'])->name('notifications.read-all');
            Route::get('/notifications/{notification}', [AdminNotificationController::class, 'open'])->name('notifications.open');
        });

        Route::middleware('admin.permission:whatsapp.view')->group(function () {
            Route::get('/whatsapp', [AdminWhatsappConversationController::class, 'index'])->name('whatsapp.index');
            Route::get('/whatsapp/poll', [AdminWhatsappConversationController::class, 'pollIndex'])->name('dashboard.poll');
            Route::get('/conversations/{conversation}', [AdminWhatsappConversationController::class, 'index'])->name('conversations.show');
            Route::get('/conversations/{conversation}/poll', [AdminWhatsappConversationController::class, 'poll'])->name('conversations.poll');
            Route::get('/messages/{message}/media', [AdminWhatsappConversationController::class, 'showMedia'])->name('messages.media');
        });

        Route::middleware('admin.permission:whatsapp.manage')->group(function () {
            Route::patch('/conversations/{conversation}/mode', [AdminWhatsappConversationController::class, 'updateMode'])->name('conversations.mode');
            Route::patch('/conversations/{conversation}/mark-unread', [AdminWhatsappConversationController::class, 'markAsUnread'])->name('conversations.mark-unread');
            Route::patch('/conversations/{conversation}/follow-up-exclusion', [AdminWhatsappConversationController::class, 'updateFollowUpExclusion'])->name('conversations.follow-up-exclusion');
            Route::post('/conversations/{conversation}/follow-ups', [AdminWhatsappConversationController::class, 'storeFollowUp'])->name('conversations.follow-ups.store');
            Route::patch('/conversations/{conversation}/follow-ups/{followUp}/cancel', [AdminWhatsappConversationController::class, 'cancelFollowUp'])->name('conversations.follow-ups.cancel');
            Route::get('/conversations/{conversation}/hoodie-quote', [AdminHoodieQuoteController::class, 'catalog'])->name('conversations.hoodie-quote.catalog');
            Route::post('/conversations/{conversation}/hoodie-quote', [AdminHoodieQuoteController::class, 'preview'])->name('conversations.hoodie-quote.preview');
            Route::post('/conversations/{conversation}/messages', [AdminWhatsappConversationController::class, 'sendMessage'])->name('conversations.messages.store');
        });

        Route::middleware('admin.permission:leads.view')->group(function () {
            Route::get('/ecommerce-orders', [\App\Http\Controllers\Admin\EcommerceOrderController::class, 'index'])->name('ecommerce-orders.index');
            Route::get('/ecommerce-orders/{order}', [\App\Http\Controllers\Admin\EcommerceOrderController::class, 'show'])->name('ecommerce-orders.show');
            Route::get('/ecommerce-orders/{order}/files/{item}/{position}', [\App\Http\Controllers\Admin\EcommerceOrderController::class, 'file'])->whereUuid('item')->where('position', \App\Support\EcommercePrintSlots::PATTERN)->name('ecommerce-orders.file');

            Route::get('/checkout-orders', [CheckoutOrderController::class, 'index'])->name('checkout-orders.index');
            Route::get('/checkout-orders/{checkout}', [CheckoutOrderController::class, 'show'])->name('checkout-orders.show');
            Route::get('/', AdminDashboardController::class)->name('dashboard');
            Route::get('/leads/export.csv', [AdminLeadController::class, 'exportCsv'])->name('leads.export');
            Route::get('/leads/board', [AdminLeadController::class, 'board'])->name('leads.board');
            Route::get('/leads/{lead}/quote-pdfs/{quotePdf}', [AdminLeadController::class, 'showQuotePdf'])->name('leads.quote-pdfs.show');
            Route::get('/leads/{lead}/mockup-files/{side}/download', [AdminLeadController::class, 'downloadMockupFile'])->name('leads.mockup-files.download');
            Route::get('/leads/{lead}/mockup-files/{side}', [AdminLeadController::class, 'showMockupFile'])->name('leads.mockup-files.show');
            Route::get('/leads/{lead}/mockup-base/{side}', [AdminLeadController::class, 'showMockupBase'])->name('leads.mockup-base.show');
            Route::get('/leads/{lead?}', [AdminLeadController::class, 'index'])->name('leads.index');
        });

        Route::middleware('admin.permission:leads.manage')->group(function () {
            Route::patch('/ecommerce-orders/{order}/status', [\App\Http\Controllers\Admin\EcommerceOrderController::class, 'status'])->middleware('admin.training.blocked')->name('ecommerce-orders.status');
            Route::patch('/ecommerce-orders/{order}/fulfillment', [\App\Http\Controllers\Admin\EcommerceOrderController::class, 'fulfillment'])->middleware('admin.training.blocked')->name('ecommerce-orders.fulfillment');
            Route::patch('/ecommerce-orders/{order}/notes', [\App\Http\Controllers\Admin\EcommerceOrderController::class, 'notes'])->middleware('admin.training.blocked')->name('ecommerce-orders.notes');
            Route::patch('/ecommerce-orders/{order}/items/{item}/variants', [\App\Http\Controllers\Admin\EcommerceOrderController::class, 'variants'])->whereUuid('item')->middleware('admin.training.blocked')->name('ecommerce-orders.variants');
            Route::patch('/ecommerce-orders/{order}/cancel', [\App\Http\Controllers\Admin\EcommerceOrderController::class, 'cancel'])->middleware('admin.training.blocked')->name('ecommerce-orders.cancel');
            Route::post('/checkout-orders/{checkout}/balance', [CheckoutOrderController::class, 'storeBalance'])->name('checkout-orders.balance.store');
            Route::post('/checkout-orders/{checkout}/balance/proforma', [CheckoutOrderController::class, 'storeBalanceProforma'])->name('checkout-orders.balance.proforma.store');
            Route::patch('/checkout-orders/{checkout}/status', [CheckoutOrderController::class, 'updateStatus'])->name('checkout-orders.status.update');
            Route::patch('/checkout-orders/{checkout}/fulfillment', [CheckoutOrderController::class, 'updateFulfillment'])->name('checkout-orders.fulfillment.update');
            Route::patch('/checkout-orders/{checkout}/items/{item}/variants', [CheckoutOrderController::class, 'updateItemVariants'])->name('checkout-orders.items.variants.update');
            Route::post('/leads', [AdminLeadController::class, 'store'])->name('leads.store');
            Route::post('/leads/{lead}/orders', [AdminLeadSalesSheetController::class, 'storeOrder'])->name('leads.orders.store');
            Route::post('/leads/{lead}/orders/{sheet}/proposal', [AdminLeadSalesSheetController::class, 'storeProposal'])->name('leads.orders.proposal.store');
            Route::post('/leads/{lead}/orders/{sheet}/checkout', [AdminLeadSalesSheetController::class, 'storeCheckout'])->name('leads.orders.checkout.store');
            Route::patch('/leads/{lead}/orders/{sheet}/checkout/{checkout}/revoke', [AdminLeadSalesSheetController::class, 'revokeCheckout'])->name('leads.orders.checkout.revoke');
            Route::delete('/leads/{lead}/orders/{sheet}', [AdminLeadSalesSheetController::class, 'destroyOrder'])->name('leads.orders.destroy');
            Route::patch('/leads/{lead}', [AdminLeadController::class, 'update'])->name('leads.update');
            Route::post('/leads/{lead}/purchase-conversion/retry', [\App\Http\Controllers\Admin\LeadPurchaseConversionController::class, 'retry'])->name('leads.purchase-conversion.retry');
            Route::post('/leads/{lead}/quote-pdfs', [AdminLeadController::class, 'storeQuotePdfs'])->name('leads.quote-pdfs.store');
            Route::delete('/leads/{lead}/quote-pdfs/{quotePdf}', [AdminLeadController::class, 'destroyQuotePdf'])->name('leads.quote-pdfs.destroy');
            Route::post('/leads/{lead}/quote-pdfs/{quotePdf}/whatsapp', [AdminLeadController::class, 'sendQuotePdfWhatsapp'])->name('leads.quote-pdfs.whatsapp');
            Route::post('/leads/{lead}/sales-sheet/items', [AdminLeadSalesSheetController::class, 'storeItem'])->name('leads.sales-items.store');
            Route::delete('/leads/{lead}/sales-sheet/items/{item}', [AdminLeadSalesSheetController::class, 'destroyItem'])->name('leads.sales-items.destroy');
            Route::post('/leads/{lead}/sales-sheet/items/{item}/prints', [AdminLeadSalesSheetController::class, 'storePrint'])->name('leads.sales-items.prints.store');
            Route::delete('/leads/{lead}/sales-sheet/items/{item}/prints/{print}', [AdminLeadSalesSheetController::class, 'destroyPrint'])->name('leads.sales-items.prints.destroy');
        });

        Route::middleware(['admin.permission:leads.manage', 'admin.permission:email.manage'])->group(function () {
            Route::post('/leads/{lead}/quote-pdfs/{quotePdf}/email', [AdminLeadController::class, 'sendQuotePdfEmail'])->name('leads.quote-pdfs.email');
        });

        Route::middleware('admin.permission:email.view')->group(function () {
            Route::get('/email', [AdminEmailController::class, 'index'])->name('email.index');
            Route::get('/email/conversations/{conversation}', [AdminEmailController::class, 'index'])->name('email.conversations.show');
            Route::get('/email/attachments/{attachment}', [AdminEmailController::class, 'downloadAttachment'])->name('email.attachments.download');
        });

        Route::middleware('admin.permission:email.manage')->group(function () {
            Route::post('/email/sync', [AdminEmailController::class, 'sync'])->name('email.sync');
            Route::post('/email/conversations', [AdminEmailController::class, 'storeConversation'])->name('email.conversations.store');
            Route::post('/email/conversations/{conversation}/messages', [AdminEmailController::class, 'sendMessage'])->name('email.messages.store');
            Route::patch('/email/conversations/{conversation}/mark-unread', [AdminEmailController::class, 'markAsUnread'])->name('email.conversations.mark-unread');
            Route::delete('/email/conversations/{conversation}', [AdminEmailController::class, 'destroyConversation'])->name('email.conversations.destroy');
        });

        Route::middleware(['admin.permission:documents.view', 'admin.training.blocked'])->group(function () {
            Route::get('/documents/payments', [AdminDocumentController::class, 'payments'])->name('documents.payments');
            Route::get('/documents/import-xml', [AdminDocumentController::class, 'importXml'])->name('documents.import-xml');
            Route::get('/documents/export-sdi', [AdminDocumentController::class, 'exportSdi'])->name('documents.export-sdi');
            Route::get('/documents', [AdminDocumentController::class, 'index'])->name('documents.index');
            Route::get('/documents/create', [AdminDocumentController::class, 'create'])->name('documents.create');
            Route::get('/documents/{document}', [AdminDocumentController::class, 'show'])->name('documents.show');
            Route::get('/documents/{document}/preview', [AdminDocumentController::class, 'preview'])->name('documents.preview');
            Route::get('/documents/{document}/xml', [AdminDocumentController::class, 'exportXml'])->name('documents.xml');
            Route::get('/documents/{document}/edit', [AdminDocumentController::class, 'edit'])->name('documents.edit');
        });

        Route::middleware(['admin.permission:documents.manage', 'admin.training.blocked'])->group(function () {
            Route::post('/ecommerce-orders/{order}/documents', [\App\Http\Controllers\Admin\EcommerceOrderController::class, 'document'])->name('ecommerce-orders.documents');
            Route::post('/ecommerce-orders/{order}/proforma/send', [\App\Http\Controllers\Admin\EcommerceOrderController::class, 'sendProforma'])->name('ecommerce-orders.proforma.send');
            Route::post('/ecommerce-orders/{order}/proforma', [\App\Http\Controllers\Admin\EcommerceOrderController::class, 'proforma'])->name('ecommerce-orders.proforma');
            Route::patch('/ecommerce-orders/{order}/payment', [\App\Http\Controllers\Admin\EcommerceOrderController::class, 'markPaid'])->name('ecommerce-orders.payment');

            Route::post('/checkout-orders/{checkout}/offline-order', [CheckoutOrderController::class, 'storeOfflineOrder'])->name('checkout-orders.offline-order.store');
            Route::post('/checkout-orders/{checkout}/proforma', [CheckoutOrderController::class, 'storeProforma'])->name('checkout-orders.proforma.store');
            Route::patch('/checkout-orders/{checkout}/payment', [CheckoutOrderController::class, 'markPaid'])->name('checkout-orders.payment.paid');
            Route::post('/documents', [AdminDocumentController::class, 'store'])->name('documents.store');
            Route::patch('/documents/{document}', [AdminDocumentController::class, 'update'])->name('documents.update');
            Route::delete('/documents/{document}', [AdminDocumentController::class, 'destroy'])->name('documents.destroy');
            Route::post('/documents/{document}/duplicate', [AdminDocumentController::class, 'duplicate'])->name('documents.duplicate');
            Route::post('/documents/{document}/relations', [AdminDocumentController::class, 'storeRelation'])->name('documents.relations.store');
            Route::delete('/documents/{document}/relations/{relation}', [AdminDocumentController::class, 'destroyRelation'])->name('documents.relations.destroy');
            Route::delete('/documents/{document}/source-links/{linkedDocument}', [AdminDocumentController::class, 'destroySourceLink'])->name('documents.source-links.destroy');
            Route::patch('/documents/{document}/payments', [AdminDocumentController::class, 'updatePayment'])->name('documents.payments.update');
        });

        Route::middleware(['admin.permission:shipments.manage', 'admin.training.blocked'])->group(function () {
            Route::get('/shipments/documents/search', [AdminShipmentController::class, 'documentSearch'])->name('shipments.documents.search');
            Route::get('/shipments/create', [AdminShipmentController::class, 'create'])->name('shipments.create');
            Route::post('/shipments', [AdminShipmentController::class, 'store'])->name('shipments.store');
            Route::post('/shipments/bordero', [AdminShipmentController::class, 'bordero'])->name('shipments.bordero');
            Route::post('/shipments/{shipment}/retry', [AdminShipmentController::class, 'retry'])->name('shipments.retry');
            Route::post('/shipments/{shipment}/parcels/{parcel}/label', [AdminShipmentController::class, 'label'])->name('shipments.parcels.label');
        });

        Route::middleware(['admin.permission:shipments.view', 'admin.training.blocked'])->group(function () {
            Route::get('/shipments', [AdminShipmentController::class, 'index'])->name('shipments.index');
            Route::get('/shipments/{shipment}', [AdminShipmentController::class, 'show'])->name('shipments.show');
        });

        Route::middleware(['admin.permission:crm_catalog.view', 'admin.training.blocked'])->group(function () {
            Route::get('/settings/crm-catalog/attributes', [\App\Http\Controllers\Admin\CrmProductAttributeController::class, 'index'])->name('crm-catalog.attributes.index');
            Route::get('/settings/crm-catalog/product-categories/{productCategory}/image', [CrmProductCategoryController::class, 'image'])->name('crm-catalog.product-categories.image');
            Route::get('/settings/crm-catalog/products/{product}/personalizations', [CrmProductPersonalizationController::class, 'index'])->name('crm-catalog.products.personalizations.index');
            Route::get('/settings/crm-catalog/mockup-assets', [CrmProductMockupController::class, 'asset'])->name('crm-catalog.mockup-assets.show');
            Route::get('/settings/crm-catalog/products/{product}/mockups', [CrmProductMockupController::class, 'index'])->name('crm-catalog.products.mockups.index');
            Route::get('/settings/crm-catalog/calculator', [CrmCalculatorSlotController::class, 'index'])->name('crm-catalog.calculator.index');
            Route::get('/settings/crm-catalog', [AdminCrmCatalogController::class, 'index'])->name('crm-catalog.index');
            Route::get('/settings/crm-catalog/products/{product}/datasheet', [AdminCrmCatalogController::class, 'datasheet'])->name('crm-catalog.products.datasheet');
        });

        Route::middleware(['admin.permission:crm_catalog.manage', 'admin.training.blocked'])->group(function () {
            Route::post('/settings/crm-catalog/attributes', [\App\Http\Controllers\Admin\CrmProductAttributeController::class, 'store'])->name('crm-catalog.attributes.store');
            Route::patch('/settings/crm-catalog/attributes/{attributeOption}', [\App\Http\Controllers\Admin\CrmProductAttributeController::class, 'update'])->name('crm-catalog.attributes.update');
            Route::delete('/settings/crm-catalog/attributes/{attributeOption}', [\App\Http\Controllers\Admin\CrmProductAttributeController::class, 'destroy'])->name('crm-catalog.attributes.destroy');
            Route::patch('/settings/crm-catalog/products/{product}/personalizations', [CrmProductPersonalizationController::class, 'update'])->name('crm-catalog.products.personalizations.update');
            Route::patch('/settings/crm-catalog/products/{product}/mockups/{color}', [CrmProductMockupController::class, 'update'])->name('crm-catalog.products.mockups.update');
            Route::patch('/settings/crm-catalog/calculator/{slot}', [CrmCalculatorSlotController::class, 'update'])->name('crm-catalog.calculator.update');
            Route::post('/settings/crm-catalog/calculator/groups', [CrmCalculatorSlotController::class, 'storeGroup'])->name('crm-catalog.calculator.groups.store');
            Route::patch('/settings/crm-catalog/calculator/groups/{group}', [CrmCalculatorSlotController::class, 'updateGroup'])->name('crm-catalog.calculator.groups.update');
            Route::post('/settings/crm-catalog/calculator/groups/{group}/slots', [CrmCalculatorSlotController::class, 'storeSlot'])->name('crm-catalog.calculator.slots.store');
            Route::delete('/settings/crm-catalog/calculator/{slot}', [CrmCalculatorSlotController::class, 'destroySlot'])->name('crm-catalog.calculator.slots.destroy');
            Route::delete('/settings/crm-catalog/calculator/groups/{group}', [CrmCalculatorSlotController::class, 'destroyGroup'])->name('crm-catalog.calculator.groups.destroy');
            Route::post('/settings/crm-catalog/brands', [CrmCatalogDirectoryController::class, 'storeBrand'])->name('crm-catalog.brands.store');
            Route::patch('/settings/crm-catalog/brands/{brand}', [CrmCatalogDirectoryController::class, 'updateBrand'])->name('crm-catalog.brands.update');
            Route::delete('/settings/crm-catalog/brands/{brand}', [CrmCatalogDirectoryController::class, 'destroyBrand'])->name('crm-catalog.brands.destroy');
            Route::post('/settings/crm-catalog/suppliers', [CrmCatalogDirectoryController::class, 'storeSupplier'])->name('crm-catalog.suppliers.store');
            Route::patch('/settings/crm-catalog/suppliers/{supplier}', [CrmCatalogDirectoryController::class, 'updateSupplier'])->name('crm-catalog.suppliers.update');
            Route::delete('/settings/crm-catalog/suppliers/{supplier}', [CrmCatalogDirectoryController::class, 'destroySupplier'])->name('crm-catalog.suppliers.destroy');
            Route::post('/settings/crm-catalog/product-categories', [CrmProductCategoryController::class, 'store'])->name('crm-catalog.product-categories.store');
            Route::patch('/settings/crm-catalog/product-categories/{productCategory}', [CrmProductCategoryController::class, 'update'])->name('crm-catalog.product-categories.update');
            Route::delete('/settings/crm-catalog/product-categories/{productCategory}', [CrmProductCategoryController::class, 'destroy'])->name('crm-catalog.product-categories.destroy');
            Route::post('/settings/crm-catalog/categories', [AdminCrmCatalogController::class, 'storeCategory'])->name('crm-catalog.categories.store');
            Route::patch('/settings/crm-catalog/categories/{category}/toggle', [AdminCrmCatalogController::class, 'toggleCategory'])->name('crm-catalog.categories.toggle');
            Route::delete('/settings/crm-catalog/categories/{category}', [AdminCrmCatalogController::class, 'destroyCategory'])->name('crm-catalog.categories.destroy');
            Route::post('/settings/crm-catalog/products', [AdminCrmCatalogController::class, 'storeProduct'])->name('crm-catalog.products.store');
            Route::patch('/settings/crm-catalog/products/{product}', [AdminCrmCatalogController::class, 'updateProduct'])->name('crm-catalog.products.update');
            Route::delete('/settings/crm-catalog/products/{product}', [AdminCrmCatalogController::class, 'destroyProduct'])->name('crm-catalog.products.destroy');
            Route::post('/settings/crm-catalog/products/{product}/tiers', [AdminCrmCatalogController::class, 'storeProductTier'])->name('crm-catalog.products.tiers.store');
            Route::patch('/settings/crm-catalog/product-tiers/{tier}', [AdminCrmCatalogController::class, 'updateProductTier'])->name('crm-catalog.products.tiers.update');
            Route::delete('/settings/crm-catalog/product-tiers/{tier}', [AdminCrmCatalogController::class, 'destroyProductTier'])->name('crm-catalog.products.tiers.destroy');
            Route::post('/settings/crm-catalog/prints', [AdminCrmCatalogController::class, 'storePrintType'])->name('crm-catalog.prints.store');
            Route::patch('/settings/crm-catalog/prints/{printType}', [AdminCrmCatalogController::class, 'updatePrintType'])->name('crm-catalog.prints.update');
            Route::delete('/settings/crm-catalog/prints/{printType}', [AdminCrmCatalogController::class, 'destroyPrintType'])->name('crm-catalog.prints.destroy');
            Route::post('/settings/crm-catalog/prints/{printType}/tiers', [AdminCrmCatalogController::class, 'storePrintTier'])->name('crm-catalog.prints.tiers.store');
            Route::patch('/settings/crm-catalog/print-tiers/{tier}', [AdminCrmCatalogController::class, 'updatePrintTier'])->name('crm-catalog.prints.tiers.update');
            Route::delete('/settings/crm-catalog/print-tiers/{tier}', [AdminCrmCatalogController::class, 'destroyPrintTier'])->name('crm-catalog.prints.tiers.destroy');
        });

        Route::middleware(['admin.permission:admin_users.manage', 'admin.training.blocked'])->group(function () {
            Route::get('/settings/users', [AdminAdminUserController::class, 'index'])->name('users.index');
            Route::post('/settings/users', [AdminAdminUserController::class, 'store'])->name('users.store');
            Route::patch('/settings/users/{adminUser}', [AdminAdminUserController::class, 'update'])->name('users.update');
            Route::put('/settings/users/{adminUser}/email-account', [AdminAdminUserController::class, 'updateEmailAccount'])->name('users.email-account.update');
        });

        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
    });
});
