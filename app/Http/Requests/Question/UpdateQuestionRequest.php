<?php

declare(strict_types=1);

namespace App\Http\Requests\Question;

/**
 * Validasi perubahan soal — aturannya identik dengan pembuatan, tidak ada
 * kolom unik yang perlu dikecualikan, jadi cukup mewarisi StoreQuestionRequest.
 */
class UpdateQuestionRequest extends StoreQuestionRequest
{
    //
}
