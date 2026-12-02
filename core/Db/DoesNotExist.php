<?php

declare(strict_types=1);

namespace Core\Db;

use Core\Http\HttpException;

/** Model.DoesNotExist. Rendered as 404 when not caught (like get_object_or_404). */
class DoesNotExist extends HttpException
{
    public function __construct(string $model)
    {
        $short = substr(strrchr('\\' . $model, '\\') ?: $model, 1);
        parent::__construct(404, "{$short} matching query does not exist.");
    }
}
