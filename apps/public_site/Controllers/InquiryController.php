<?php

declare(strict_types=1);

namespace Apps\public_site\Controllers;

use Apps\public_site\Forms\ContactForm;
use Apps\public_site\Forms\PartnerForm;
use Apps\public_site\Models\Contact;
use Apps\public_site\Models\Partner;
use Core\Http\JsonResponse;
use Core\Http\Request;
use Core\Http\Response;

/**
 * /contact and /partner pages and their form endpoints.
 *
 * Note: the old pages only pretended to send (a 1.5 s timer, nothing was stored). These forms
 * save to the same contacts / partners tables the old back office lists.
 */
final class InquiryController
{
    public function contactPage(Request $request): Response
    {
        return PageController::render($request, '@public_site/contact.html.twig');
    }

    public function partnerPage(Request $request): Response
    {
        return PageController::render($request, '@public_site/partner.html.twig');
    }

    public function submitContact(Request $request): Response
    {
        $data = ContactForm::fromRequest($request)->validated();
        Contact::create($data);
        return new JsonResponse(['status' => 'success'], 201);
    }

    public function submitPartner(Request $request): Response
    {
        $data = PartnerForm::fromRequest($request)->validated();
        Partner::create($data);
        return new JsonResponse(['status' => 'success'], 201);
    }
}
