<?php

declare(strict_types=1);

namespace Core\Http;

/** HttpResponseRedirect. */
class RedirectResponse extends Response
{
    public function __construct(public readonly string $url, int $status = 302)
    {
        parent::__construct('', $status, ['Location' => $url]);
    }
}
