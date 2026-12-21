<?php

use Illuminate\Support\Facades\Route;
use Modules\Exhibition\Http\Admin\Controllers\AssetController;
use Modules\Exhibition\Http\Applicant\Controllers\ArtistApplicationController;
use Modules\Exhibition\Http\Applicant\Controllers\ArtistRegistrationController;
use Modules\Exhibition\Http\Applicant\Controllers\ArtistVerificationController;
use Modules\Exhibition\Http\Artist\Controllers\ArtistDashboardController;
use Modules\Exhibition\Http\Artist\Controllers\ArtistDisputeController;
use Modules\Exhibition\Http\Artist\Controllers\ArtistEarningsController;
use Modules\Exhibition\Http\Artist\Controllers\ArtistFulfillmentController;
use Modules\Exhibition\Http\Artist\Controllers\ArtistNotificationController;
use Modules\Exhibition\Http\Artist\Controllers\ArtistVirtualExhibitionController;
use Modules\Exhibition\Http\Artist\Controllers\ArtworkAuthenticityController;
use Modules\Exhibition\Http\Artist\Controllers\ArtworkController;
use Modules\Exhibition\Http\Artist\Controllers\ArtworkInventoryController;
use Modules\Exhibition\Http\Artist\Controllers\ArtworkMediaController;
use Modules\Exhibition\Http\Artist\Controllers\ArtworkPricingController;
use Modules\Exhibition\Http\Artist\Controllers\ArtworkReviewController;
use Modules\Exhibition\Http\Customer\Controllers\CustomerDisputeController;
use Modules\Exhibition\Http\PublicSite\Controllers\PublicArtworkController;
use Modules\Exhibition\Http\PublicSite\Controllers\PublicVirtualExhibitionController;
use Modules\Exhibition\Http\PublicSite\Controllers\Ve03CartBridgeController;
use Modules\Exhibition\Http\PublicSite\Controllers\Ve03PublicRuntimeController;

Route::get('/assets/exhibitions.css', [AssetController::class, 'stylesheet'])->name('assets.stylesheet');
Route::get('/assets/flags/{country}.svg', [AssetController::class, 'flag'])->where('country', '[A-Za-z]{2}')->name('assets.flag');
Route::get('/assets/virtual-exhibition.js', [AssetController::class, 'virtualExhibitionScript'])->name('assets.virtual-exhibition-script');
Route::get('/assets/ve03-artist-placement.js', [AssetController::class, 've03ArtistPlacementScript'])->name('assets.ve03-artist-placement-script');
Route::get('/assets/ve03-viewer.js', [Ve03PublicRuntimeController::class, 'script'])->name('virtual.ve03.script');
Route::get('/assets/ve03-viewer.css', [Ve03PublicRuntimeController::class, 'stylesheet'])->name('virtual.ve03.stylesheet');
Route::get('/assets/ve03/finish/marble.jpg', [Ve03PublicRuntimeController::class, 'marble'])->name('virtual.ve03.marble');
Route::get('/assets/ve03/avatar/{avatar}.glb', [Ve03PublicRuntimeController::class, 'avatar'])
    ->whereIn('avatar', ['sam', 'maya', 'jordan', 'harper'])
    ->name('virtual.ve03.avatar');

Route::get('/assets/ve03/basis/{asset}', [Ve03PublicRuntimeController::class, 'transcoder'])
    ->whereIn('asset', ['basis_transcoder.js', 'basis_transcoder.wasm'])->name('virtual.ve03.transcoder');
Route::get('/artist/register', [ArtistRegistrationController::class, 'create'])->name('artist.register');
Route::post('/artist/register', [ArtistRegistrationController::class, 'store'])
    ->middleware(['guest', 'throttle:5,1'])->name('artist.register.store');
Route::get('/artworks', [PublicArtworkController::class, 'index'])->name('artworks.index');
Route::get('/artworks/{artwork}', [PublicArtworkController::class, 'show'])->name('artworks.show');
Route::get('/artworks/{artwork}/media/{media}', [PublicArtworkController::class, 'media'])->name('artworks.media');
Route::get('/virtual', [PublicVirtualExhibitionController::class, 'index'])->name('virtual.index');
Route::get('/virtual/_calibration', [PublicVirtualExhibitionController::class, 'calibration'])->name('virtual.calibration');
Route::get('/virtual/_calibration/panorama', [PublicVirtualExhibitionController::class, 'calibrationPanorama'])->name('virtual.calibration.panorama');
Route::get('/virtual/assets/{hash}/{asset}.glb', [Ve03PublicRuntimeController::class, 'asset'])
    ->where('hash', '[a-fA-F0-9]{64}')->whereIn('asset', ['environment', 'collision'])->name('virtual.ve03.asset');
Route::get('/virtual/{room}/placements/{placement}/popup.json', [Ve03PublicRuntimeController::class, 'placementPopup'])
    ->name('virtual.ve03.placement-popup');
Route::get('/virtual/{room}/placements/{placement}/artwork-{variant}.jpg', [Ve03PublicRuntimeController::class, 'placementDerivative'])
    ->whereIn('variant', ['room', 'near', 'popup'])->name('virtual.ve03.placement-derivative');
Route::get('/virtual/{room}/runtime-manifest.json', [Ve03PublicRuntimeController::class, 'manifest'])->name('virtual.ve03.manifest');
Route::get('/virtual/{room}/availability.json', [Ve03PublicRuntimeController::class, 'availability'])
    ->middleware('throttle:120,1')->name('virtual.ve03.availability');
Route::post('/virtual/{room}/telemetry', [Ve03PublicRuntimeController::class, 'telemetry'])->middleware('throttle:60,1')->name('virtual.ve03.telemetry');
Route::get('/virtual/cart/summary.json', [Ve03CartBridgeController::class, 'summary'])->name('virtual.ve03.cart.summary');
Route::post('/virtual/cart/items', [Ve03CartBridgeController::class, 'add'])->middleware('throttle:30,1')->name('virtual.ve03.cart.items.store');
Route::delete('/virtual/cart/items/{variant}', [Ve03CartBridgeController::class, 'remove'])->middleware('throttle:30,1')->name('virtual.ve03.cart.items.destroy');
Route::post('/virtual/cart/checkout', [Ve03CartBridgeController::class, 'checkout'])->middleware('throttle:30,1')->name('virtual.ve03.cart.checkout');
Route::get('/virtual/{room}', [PublicVirtualExhibitionController::class, 'show'])->name('virtual.show');
Route::get('/virtual/{room}/panorama', [PublicVirtualExhibitionController::class, 'panorama'])->name('virtual.panorama');

Route::middleware('auth')->group(function (): void {
    Route::get('/cases', [CustomerDisputeController::class, 'index'])->name('cases.index');
    Route::get('/cases/create', [CustomerDisputeController::class, 'create'])->name('cases.create');
    Route::post('/cases', [CustomerDisputeController::class, 'store'])->middleware('throttle:10,1')->name('cases.store');
    Route::get('/cases/{case}', [CustomerDisputeController::class, 'show'])->name('cases.show');
    Route::post('/cases/{case}/messages', [CustomerDisputeController::class, 'message'])->name('cases.message');
    Route::post('/artworks/{artwork}/inquiries', [PublicArtworkController::class, 'inquire'])->middleware('throttle:10,1')->name('artworks.inquire');
    Route::get('/', [ArtistApplicationController::class, 'application'])->name('application');
    Route::get('/application', [ArtistApplicationController::class, 'application'])->name('application.edit');
    Route::post('/application/draft', [ArtistApplicationController::class, 'saveDraft'])->middleware('throttle:30,1')->name('application.draft');
    Route::post('/application/submit', [ArtistApplicationController::class, 'submit'])->middleware('throttle:10,1')->name('application.submit');
    Route::get('/application/status', [ArtistApplicationController::class, 'status'])->name('application.status');
    Route::get('/application/samples/{sample}', [ArtistApplicationController::class, 'downloadSample'])->name('application.samples.download');
    Route::get('/application/samples/{sample}/preview', [ArtistApplicationController::class, 'previewSample'])->name('application.samples.preview');
    Route::get('/application/supporting-documents/{document}', [ArtistApplicationController::class, 'downloadSupportingDocument'])->name('application.supporting-documents.download');
    Route::get('/verification', [ArtistVerificationController::class, 'show'])->name('verification.show');
    Route::get('/verification/identity', [ArtistVerificationController::class, 'identity'])->name('verification.identity');
    Route::get('/verification/agreement', [ArtistVerificationController::class, 'agreement'])->name('verification.agreement');
    Route::get('/verification/payout', [ArtistVerificationController::class, 'payout'])->name('verification.payout');
    Route::post('/verification/documents', [ArtistVerificationController::class, 'uploadDocuments'])->middleware('throttle:10,1')->name('verification.documents.upload');
    Route::get('/verification/documents/{document}', [ArtistVerificationController::class, 'downloadDocument'])->middleware('signed')->name('verification.documents.download');
    Route::post('/verification/payout', [ArtistVerificationController::class, 'savePayout'])->name('verification.payout.save');
    Route::post('/verification/agreement/accept', [ArtistVerificationController::class, 'acceptAgreement'])->name('verification.agreement.accept');
    Route::prefix('dashboard')->name('dashboard.')->group(function (): void {
        Route::get('/', [ArtistDashboardController::class, 'overview'])->name('overview');
        Route::get('/artworks', [ArtistDashboardController::class, 'artworks'])->name('artworks');
        Route::get('/artworks/create', [ArtworkController::class, 'create'])->name('artworks.create');
        Route::post('/artworks/autosave', [ArtworkController::class, 'autosave'])->middleware('throttle:60,1')->name('artworks.autosave.store');
        Route::post('/artworks', [ArtworkController::class, 'store'])->middleware('throttle:30,1')->name('artworks.store');
        Route::post('/artworks/{artwork}/duplicate', [ArtworkController::class, 'duplicate'])->middleware('throttle:10,1')->name('artworks.duplicate');
        Route::post('/artworks/{artwork}/delete', [ArtworkController::class, 'destroy'])->middleware('throttle:10,1')->name('artworks.destroy');
        Route::get('/artworks/{artwork}', [ArtworkController::class, 'show'])->name('artworks.show');
        Route::get('/artworks/{artwork}/edit', [ArtworkController::class, 'edit'])->name('artworks.edit');
        Route::post('/artworks/{artwork}/save', [ArtworkController::class, 'update'])->middleware('throttle:30,1')->name('artworks.update');
        Route::post('/artworks/{artwork}/autosave', [ArtworkController::class, 'autosave'])->middleware('throttle:60,1')->name('artworks.autosave.update');
        Route::get('/artworks/{artwork}/preview', [ArtworkController::class, 'preview'])->name('artworks.preview');
        Route::get('/artworks/{artwork}/media', [ArtworkMediaController::class, 'index'])->name('artworks.media.index');
        Route::post('/artworks/{artwork}/media', [ArtworkMediaController::class, 'upload'])->middleware('throttle:10,1')->name('artworks.media.upload');
        Route::post('/artworks/{artwork}/media/reorder', [ArtworkMediaController::class, 'reorder'])->name('artworks.media.reorder');
        Route::post('/artworks/{artwork}/media/{media}/primary', [ArtworkMediaController::class, 'primary'])->name('artworks.media.primary');
        Route::post('/artworks/{artwork}/media/{media}/replace', [ArtworkMediaController::class, 'replace'])->name('artworks.media.replace');
        Route::post('/artworks/{artwork}/media/{media}/delete', [ArtworkMediaController::class, 'delete'])->name('artworks.media.delete');
        Route::get('/artworks/{artwork}/media/{media}/display', [ArtworkMediaController::class, 'display'])->middleware('signed')->name('artworks.media.display');
        Route::get('/artworks/{artwork}/media/{media}/original', [ArtworkMediaController::class, 'original'])->middleware('signed')->name('artworks.media.original');
        Route::get('/artworks/{artwork}/authenticity', [ArtworkAuthenticityController::class, 'show'])->name('artworks.authenticity.show');
        Route::post('/artworks/{artwork}/authenticity/save', [ArtworkAuthenticityController::class, 'save'])->middleware('throttle:10,1')->name('artworks.authenticity.save');
        Route::post('/artworks/{artwork}/authenticity/declaration', [ArtworkAuthenticityController::class, 'declare'])->name('artworks.authenticity.declare');
        Route::post('/artworks/{artwork}/authenticity/evidence', [ArtworkAuthenticityController::class, 'evidence'])->middleware('throttle:10,1')->name('artworks.authenticity.evidence');
        Route::post('/artworks/{artwork}/authenticity/provenance', [ArtworkAuthenticityController::class, 'provenance'])->name('artworks.authenticity.provenance');
        Route::get('/artworks/{artwork}/authenticity/evidence/{evidence}', [ArtworkAuthenticityController::class, 'download'])->middleware('signed')->name('artworks.authenticity.evidence.download');
        Route::get('/artworks/{artwork}/pricing', [ArtworkPricingController::class, 'show'])->name('artworks.pricing.show');
        Route::post('/artworks/{artwork}/pricing', [ArtworkPricingController::class, 'submit'])->name('artworks.pricing.submit');
        Route::post('/artworks/{artwork}/pricing/evidence', [ArtworkPricingController::class, 'evidence'])->middleware('throttle:10,1')->name('artworks.pricing.evidence');
        Route::post('/artworks/{artwork}/pricing/accept', [ArtworkPricingController::class, 'accept'])->name('artworks.pricing.accept');
        Route::get('/artworks/{artwork}/pricing/evidence/{evidence}', [ArtworkPricingController::class, 'download'])->middleware('signed')->name('artworks.pricing.evidence.download');
        Route::get('/artworks/{artwork}/review', [ArtworkReviewController::class, 'show'])->name('artworks.review.show');
        Route::post('/artworks/{artwork}/review/comments/{comment}/reply', [ArtworkReviewController::class, 'reply'])->name('artworks.review.reply');
        Route::post('/artworks/{artwork}/review/resubmit', [ArtworkReviewController::class, 'resubmit'])->name('artworks.review.resubmit');
        Route::get('/artworks/{artwork}/inventory', [ArtworkInventoryController::class, 'show'])->name('artworks.inventory.show');
        Route::get('/virtual-exhibition', [ArtistVirtualExhibitionController::class, 'index'])->middleware('permission:exhibitions.virtual.artist.view')->name('virtual.index');
        Route::get('/virtual-exhibition/placement', [ArtistVirtualExhibitionController::class, 'place'])->middleware('permission:exhibitions.virtual.artist.view')->name('virtual.place');
        Route::get('/virtual-exhibition/artworks/{artwork}/placement', [ArtistVirtualExhibitionController::class, 'place'])->middleware('permission:exhibitions.virtual.artist.view')->name('virtual.place.artwork');
        Route::get('/virtual-exhibition/artworks/{artwork}/manifest.json', [ArtistVirtualExhibitionController::class, 'manifest'])->middleware('permission:exhibitions.virtual.artist.view')->name('virtual.manifest');
        Route::post('/virtual-exhibition/holds', [ArtistVirtualExhibitionController::class, 'hold'])->middleware(['permission:exhibitions.virtual.artist.submit', 'throttle:20,1'])->name('virtual.holds.create');
        Route::post('/virtual-exhibition/holds/{token}/refresh', [ArtistVirtualExhibitionController::class, 'refreshHold'])->middleware(['permission:exhibitions.virtual.artist.submit', 'throttle:20,1'])->name('virtual.holds.refresh');
        Route::post('/virtual-exhibition/holds/{token}/release', [ArtistVirtualExhibitionController::class, 'releaseHold'])->middleware(['permission:exhibitions.virtual.artist.submit', 'throttle:20,1'])->name('virtual.holds.release');
        Route::post('/virtual-exhibition/placements', [ArtistVirtualExhibitionController::class, 'submit'])->middleware(['permission:exhibitions.virtual.artist.submit', 'throttle:10,1'])->name('virtual.submit');
        Route::post('/virtual-exhibition/placements/{placement}/move', [ArtistVirtualExhibitionController::class, 'move'])->middleware(['permission:exhibitions.virtual.artist.submit', 'throttle:10,1'])->name('virtual.move');
        Route::post('/virtual-exhibition/placements/{placement}/withdraw', [ArtistVirtualExhibitionController::class, 'withdraw'])->middleware(['permission:exhibitions.virtual.artist.withdraw', 'throttle:10,1'])->name('virtual.withdraw');
        Route::post('/virtual-exhibition/placements/{placement}/republish-request', [ArtistVirtualExhibitionController::class, 'requestRepublish'])->middleware(['permission:exhibitions.virtual.artist.submit', 'throttle:5,10'])->name('virtual.republish-request');
        Route::post('/virtual-exhibition/placements/{placement}/resubmit', [ArtistVirtualExhibitionController::class, 'resubmit'])->middleware(['permission:exhibitions.virtual.artist.submit', 'throttle:10,1'])->name('virtual.resubmit');
        Route::get('/sales', [ArtistFulfillmentController::class, 'index'])->name('sales');
        Route::get('/sales/{fulfillment}', [ArtistFulfillmentController::class, 'show'])->name('fulfillment.show');
        Route::get('/earnings', [ArtistEarningsController::class, 'index'])->name('earnings');
        Route::get('/earnings/{settlement}', [ArtistEarningsController::class, 'show'])->name('earnings.show');
        Route::post('/earnings/{settlement}/request-payout', [ArtistEarningsController::class, 'requestPayout'])->middleware('throttle:10,1')->name('earnings.request-payout');
        Route::post('/earnings/{settlement}/confirm-receipt', [ArtistEarningsController::class, 'confirmReceipt'])->middleware('throttle:10,1')->name('earnings.confirm-receipt');
        Route::post('/earnings/{settlement}/report-receipt-issue', [ArtistEarningsController::class, 'reportReceiptIssue'])->middleware('throttle:5,1')->name('earnings.report-receipt-issue');
        Route::get('/earnings/{settlement}/download', [ArtistEarningsController::class, 'download'])->name('earnings.download');
        Route::get('/cases', [ArtistDisputeController::class, 'index'])->name('cases.index');
        Route::get('/cases/{case}', [ArtistDisputeController::class, 'show'])->name('cases.show');
        Route::post('/cases/{case}/messages', [ArtistDisputeController::class, 'message'])->name('cases.message');
        Route::get('/cases/{case}/evidence/{evidence}', [ArtistDisputeController::class, 'download'])->name('cases.evidence.download');
        Route::get('/profile', [ArtistDashboardController::class, 'profile'])->name('profile');
        Route::post('/profile', [ArtistDashboardController::class, 'updateProfile'])->middleware('throttle:20,1')->name('profile.update');
        Route::post('/profile/password', [ArtistDashboardController::class, 'updatePassword'])->middleware('throttle:10,1')->name('profile.password');
        Route::get('/notifications', [ArtistNotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/{notification}/read', [ArtistNotificationController::class, 'read'])->name('notifications.read');
        Route::get('/support', [ArtistDashboardController::class, 'support'])->name('support');
        Route::post('/support', [ArtistDashboardController::class, 'createTicket'])->name('support.create');
        Route::get('/support/{ticket}', [ArtistDashboardController::class, 'showTicket'])->name('support.show');
        Route::post('/support/{ticket}/messages', [ArtistDashboardController::class, 'addMessage'])->name('support.messages.create');
    });
});
