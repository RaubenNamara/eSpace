<?php

declare(strict_types=1);

namespace eSpace\App\Controllers;

use eSpace\App\Support\ENoteImages;

/**
 * The facts the eNote reader needs to show a page's pictures fast (see App\Support\ENoteImages):
 * for each picture address on the pages, where its fast copies are, its size and its blurred
 * preview. Pictures not prepared yet are prepared here while there is time; the rest come back
 * empty (the reader shows them as they are) and are ready the next time.
 * POST /enote-images/meta { srcs: [...] } - any signed-in user (the pictures themselves still go
 * through file.php's sign-in check).
 */
class ENoteImagesController extends Controller
{
    private const MAX_SRCS = 400;
    private const TIME_BUDGET = 6.0;

    public function meta(): void
    {
        if (!$this->isAuthenticated()) {
            $this->unauthorized();
            return;
        }
        // making copies can take a few seconds: don't hold the session (every other request waits on it)
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $srcs = $this->input('srcs');
        if (!is_array($srcs)) {
            $this->validationError(['srcs' => 'A list of picture addresses is required']);
            return;
        }
        $deadline = microtime(true) + self::TIME_BUDGET;
        $out = [];
        foreach (array_slice(array_values(array_unique(array_filter($srcs, 'is_string'))), 0, self::MAX_SRCS) as $src) {
            try {
                $rel = ENoteImages::relFor($src, $deadline);
                $m = $rel !== null ? ENoteImages::meta($rel, $deadline) : null;
            } catch (\Throwable $e) {
                error_log('[enote images] ' . $e->getMessage());
                $m = null;
            }
            if ($m) {
                $out[$src] = ['path' => '/uploads/enotes/' . $rel] + $m;
            }
        }
        $this->success(['images' => (object) $out]);
    }
}
