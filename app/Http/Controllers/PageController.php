<?php

namespace App\Http\Controllers;

use App\Models\ContactInquiry;
use App\Models\MembershipSubscription;
use App\Models\SiteSetting;
use App\Services\Google\GoogleEcommerceHelper;
use App\Services\Google\GoogleEventDispatcher;
use App\Services\Meta\MetaAttributionService;
use App\Services\Meta\MetaEventDispatcher;
use App\Services\Meta\MetaProductCatalogHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PageController extends Controller
{
    public function __construct(
        protected MetaEventDispatcher $metaDispatcher,
        protected MetaProductCatalogHelper $catalogHelper,
        protected MetaAttributionService $metaAttribution,
        protected GoogleEventDispatcher $googleDispatcher
    ) {}

    public function about(): View
    {
        $ghatLocation = SiteSetting::get('ghat_location_default', 'Sacred Ganga Ghat, Haridwar');

        return view('pages.about', compact('ghatLocation'));
    }

    public function faqs(): View
    {
        $membershipFee = SiteSetting::get('membership_fee', '500');
        $shippingRate = SiteSetting::get('shipping_charge', '149');
        $billing = MembershipSubscription::getMonthlyBillingDetails();
        $monthlyAutoDebit = $billing['total_monthly_charge'];
        $monthlyProductPrice = $billing['product_price'];
        $monthlyDeliveryCharge = $billing['delivery_charge'];

        return view('pages.faqs', compact('membershipFee', 'shippingRate', 'monthlyAutoDebit', 'monthlyProductPrice', 'monthlyDeliveryCharge'));
    }

    public function contact(Request $request): View
    {
        $supportPhone = SiteSetting::get('support_phone', '+91 7042482555');
        $supportEmail = SiteSetting::get('support_email', 'sales@haridwarbliss.com');

        return view('pages.contact', compact('supportPhone', 'supportEmail'));
    }

    public function onlinePuja(Request $request): View
    {
        $supportPhone = SiteSetting::get('support_phone', '+91 7042482555');
        $supportEmail = SiteSetting::get('support_email', 'sales@haridwarbliss.com');

        $this->metaDispatcher->dispatchDual(
            eventName: 'ViewContent',
            customData: [
                'content_type' => 'product_group',
                'content_ids' => [
                    $this->catalogHelper->pujaPackageContentId(5100),
                    $this->catalogHelper->pujaPackageContentId(11000),
                ],
                'content_name' => 'Haridwar Online Puja & Vedic Rituals',
                'content_category' => 'Online Puja',
                'currency' => MetaProductCatalogHelper::CURRENCY,
            ],
            request: $request,
            user: $request->user()
        );

        $this->googleDispatcher->dispatchBrowser(
            eventName: 'view_item_list',
            params: [
                'item_list_id' => 'online_puja',
                'item_list_name' => 'Haridwar Online Puja & Vedic Rituals',
                'items' => [
                    [
                        'item_id' => $this->catalogHelper->pujaPackageContentId(5100),
                        'item_name' => 'Vedic Sacred Puja Package 1',
                        'item_brand' => GoogleEcommerceHelper::BRAND,
                        'item_category' => 'Online Puja',
                        'price' => 5100.00,
                        'quantity' => 1,
                        'index' => 0,
                    ],
                    [
                        'item_id' => $this->catalogHelper->pujaPackageContentId(11000),
                        'item_name' => 'Maha Rudrabhishek & Vedic Puja Package 2',
                        'item_brand' => GoogleEcommerceHelper::BRAND,
                        'item_category' => 'Online Puja',
                        'price' => 11000.00,
                        'quantity' => 1,
                        'index' => 1,
                    ],
                ],
            ],
            request: $request,
            user: $request->user()
        );

        return view('pages.online-puja', compact('supportPhone', 'supportEmail'));
    }

    public function submitOnlinePujaBooking(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'package' => 'required|string|max:255',
            'devotee_name' => 'required|string|max:255',
            'gotra' => 'required|string|max:100',
            'puja_date' => 'required|date',
            'phone' => 'required|string|max:25',
            'email' => 'nullable|email|max:255',
            'occasion' => 'nullable|string|max:255',
            'address_line' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'pincode' => ['required', 'digits:6'],
            'special_instructions' => 'nullable|string|max:1000',
            'terms_agreed' => 'accepted',
        ]);

        $validated['shipping_address'] = "{$validated['address_line']}, {$validated['city']}, {$validated['state']} - {$validated['pincode']}";

        $packageName = $validated['package'];
        $amount = (str_contains($packageName, '11,000') || str_contains($packageName, '11000') || str_contains($packageName, 'पैकेज 2'))
            ? 11000.00
            : 5100.00;

        $message = "Online Puja Request Details:\n"
            ."Package: {$validated['package']}\n"
            ."Devotee Name: {$validated['devotee_name']}\n"
            ."Gotra: {$validated['gotra']}\n"
            ."Auspicious Date: {$validated['puja_date']}\n"
            .'Occasion: '.($validated['occasion'] ?? 'General Auspicious Blessing')."\n"
            ."Prasad Delivery Address: {$validated['shipping_address']}\n"
            .'Special Notes / Sankalp: '.($validated['special_instructions'] ?? 'None')."\n"
            ."Submission Mode: Request / Inquiry (No Online Payment Collected)\n"
            ."Agreement: Devotee agreed to Haridwar Ghat E-Puja Terms & Conditions.\n";

        $attributionFields = $this->metaAttribution->getDbAttributionFields($request, $request->user());

        $inquiry = ContactInquiry::create([
            'name' => $validated['devotee_name'],
            'email' => $validated['email'] ?? 'devotee@haridwarbliss.com',
            'phone' => $validated['phone'],
            'subject' => 'Online Puja Booking: '.$validated['package'],
            'amount' => $amount,
            'payment_method' => 'inquiry',
            'payment_status' => 'unpaid',
            'razorpay_payment_id' => null,
            'razorpay_order_id' => null,
            'razorpay_signature' => null,
            'message' => $message,
            'status' => 'unread',
            ...$attributionFields,
        ]);

        $pujaUserData = [
            'full_name' => $validated['devotee_name'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'],
            'city' => $validated['city'],
            'state' => $validated['state'],
            'postal_code' => $validated['pincode'],
            'country' => 'in',
            'external_id' => 'hb_puja_'.$inquiry->id,
        ];

        $this->metaDispatcher->trackOnlinePujaBooking(
            inquiry: $inquiry,
            packageName: $validated['package'],
            amount: $amount,
            rawUserData: $pujaUserData,
            trackPurchase: false,
            request: $request,
            flashToBrowser: true
        );

        $this->googleDispatcher->trackOnlinePujaBooking(
            inquiry: $inquiry,
            packageName: $validated['package'],
            amount: $amount,
            rawUserData: $pujaUserData,
            trackPurchase: false,
            request: $request,
            flashToBrowser: true
        );

        return back()->with('booking_success', [
            'package' => $validated['package'],
            'devotee_name' => $validated['devotee_name'],
            'gotra' => $validated['gotra'],
            'puja_date' => $validated['puja_date'],
            'phone' => $validated['phone'],
            'amount' => $amount,
        ]);
    }

    public function submitContact(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:25',
            'subject' => 'required|string|max:255',
            'message' => 'required|string|max:3000',
        ]);

        $attributionFields = $this->metaAttribution->getDbAttributionFields($request, $request->user());

        $inquiry = ContactInquiry::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'subject' => $validated['subject'],
            'message' => $validated['message'],
            'status' => 'unread',
            ...$attributionFields,
        ]);

        $this->metaDispatcher->trackContactInquiry($inquiry, $request, flashToBrowser: true);
        $this->googleDispatcher->trackContactInquiry($inquiry, $request, flashToBrowser: true);

        return back()->with('success', 'Jai Gange! Your message has been received. Our sewa team will respond within 24 hours.');
    }

    public function terms(): View
    {
        $membershipFee = (float) SiteSetting::get('membership_fee', 500);
        $validityYears = (int) SiteSetting::get('membership_validity_years', 5);
        $shippingRate = (float) SiteSetting::get('shipping_charge', 149);
        $supportEmail = SiteSetting::get('support_email', 'sales@haridwarbliss.com');
        $supportPhone = SiteSetting::get('support_phone', '+91 7042482555');

        $billing = MembershipSubscription::getMonthlyBillingDetails();
        $monthlyProduct = $billing['product'];
        $monthlyProductPrice = $billing['product_price'];
        $monthlyDeliveryCharge = $billing['delivery_charge'];
        $monthlyAutoDebit = $billing['total_monthly_charge'];
        $monthlyVolume = $monthlyProduct?->volume_ml ?? 500;

        return view('pages.terms', compact(
            'membershipFee',
            'validityYears',
            'shippingRate',
            'supportEmail',
            'supportPhone',
            'monthlyProduct',
            'monthlyProductPrice',
            'monthlyDeliveryCharge',
            'monthlyAutoDebit',
            'monthlyVolume'
        ));
    }

    public function privacy(): View
    {
        return view('pages.privacy');
    }

    public function whyChooseUs(): View
    {
        $membershipFee = (float) SiteSetting::get('membership_fee', 500);
        $validityYears = (int) SiteSetting::get('membership_validity_years', 5);
        $shippingRate = (float) SiteSetting::get('shipping_charge', 149);

        $billing = MembershipSubscription::getMonthlyBillingDetails();
        $monthlyProduct = $billing['product'];
        $monthlyProductPrice = $billing['product_price'];
        $monthlyDeliveryCharge = $billing['delivery_charge'];
        $monthlyAutoDebit = $billing['total_monthly_charge'];
        $monthlyVolume = $monthlyProduct?->volume_ml ?? 500;

        return view('pages.why-choose-us', compact(
            'membershipFee',
            'validityYears',
            'shippingRate',
            'monthlyProductPrice',
            'monthlyDeliveryCharge',
            'monthlyAutoDebit',
            'monthlyVolume'
        ));
    }

    public function cancellationPolicy(): View
    {
        $membershipFee = (float) SiteSetting::get('membership_fee', 500);
        $validityYears = (int) SiteSetting::get('membership_validity_years', 5);
        $supportEmail = SiteSetting::get('support_email', 'sales@haridwarbliss.com');
        $supportPhone = SiteSetting::get('support_phone', '+91 7042482555');

        $billing = MembershipSubscription::getMonthlyBillingDetails();
        $monthlyAutoDebit = $billing['total_monthly_charge'];

        return view('pages.cancellation-policy', compact(
            'membershipFee',
            'validityYears',
            'monthlyAutoDebit',
            'supportEmail',
            'supportPhone'
        ));
    }

    public function paymentDeliveryPolicy(): View
    {
        $membershipFee = (float) SiteSetting::get('membership_fee', 500);
        $validityYears = (int) SiteSetting::get('membership_validity_years', 5);
        $shippingRate = (float) SiteSetting::get('shipping_charge', 149);
        $memberShippingSetting = SiteSetting::get('member_shipping_charge');
        $memberShippingRate = ($memberShippingSetting !== null && $memberShippingSetting !== '') ? (float) $memberShippingSetting : $shippingRate;
        $supportEmail = SiteSetting::get('support_email', 'sales@haridwarbliss.com');
        $supportPhone = SiteSetting::get('support_phone', '+91 7042482555');

        $billing = MembershipSubscription::getMonthlyBillingDetails();
        $monthlyProductPrice = $billing['product_price'];
        $monthlyDeliveryCharge = $billing['delivery_charge'];
        $monthlyAutoDebit = $billing['total_monthly_charge'];

        return view('pages.payment-delivery-policy', compact(
            'membershipFee',
            'validityYears',
            'shippingRate',
            'memberShippingRate',
            'monthlyProductPrice',
            'monthlyDeliveryCharge',
            'monthlyAutoDebit',
            'supportEmail',
            'supportPhone'
        ));
    }
}
