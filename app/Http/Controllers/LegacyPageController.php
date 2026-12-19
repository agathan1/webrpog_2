<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Transitional adapter for the original procedural modules.
 * The Laravel router owns URL dispatch; each allow-listed legacy endpoint
 * executes in an output buffer with the original isolated PHP session.
 */
class LegacyPageController extends Controller
{
    private const ALLOWED = [
        'index.php',
        'login-anggota.php',
        'login-kurir.php',
        'login-petani.php',
        'portal-anggota.php',
        'portal-checkout.php',
        'portal-kurir.php',
        'portal-pesanan.php',
        'portal-petani.php',
        'portal-produk.php',
        'kuliner.php',
    ];

    public function home(Request $request): Response
    {
        return $this->runLegacyScript($request, 'index.php');
    }

    public function page(Request $request, string $script): Response
    {
        $filename = $script.'.php';
        abort_unless(in_array($filename, self::ALLOWED, true), 404);

        return $this->runLegacyScript($request, $filename);
    }

    private function runLegacyScript(Request $request, string $filename): Response
    {
        $path = base_path('legacy/'.$filename);
        abort_unless(is_file($path), 404);

        // The legacy code uses the executing script name to select a portal session.
        $_SERVER['SCRIPT_NAME'] = '/'.$filename;
        $_SERVER['PHP_SELF'] = '/'.$filename;
        $_SERVER['REQUEST_METHOD'] = $request->method();
        $_SERVER['REMOTE_ADDR'] = $request->ip() ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $_GET = $request->query->all();
        // PHP's native POST/FILES arrays are retained so upload_tmp_name remains valid.

        $baseBufferLevel = ob_get_level();
        ob_start();

        try {
            $runner = static function (string $legacyFile): void {
                include $legacyFile;
            };
            $runner($path);
            $body = (string) ob_get_clean();
        } catch (\LegacyRedirectException $e) {
            while (ob_get_level() > $baseBufferLevel) {
                ob_end_clean();
            }
            $response = response('', 302)->header('Location', $e->target);
            $this->copyNativeHeadersTo($response);
            $this->clearNativeHeaders();
            return $response;
        } catch (\LegacyAbortException $e) {
            while (ob_get_level() > $baseBufferLevel) {
                ob_end_clean();
            }
            $response = response($e->getMessage(), $e->status);
            $this->copyNativeHeadersTo($response);
            $this->clearNativeHeaders();
            return $response;
        } catch (Throwable $e) {
            while (ob_get_level() > $baseBufferLevel) {
                ob_end_clean();
            }
            throw $e;
        }

        $status = http_response_code();
        $response = response($body, is_int($status) && $status >= 100 ? $status : 200);

        foreach (headers_list() as $headerLine) {
            if (!str_contains($headerLine, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $headerLine, 2);
            $name = trim($name);
            $value = trim($value);

            if (strcasecmp($name, 'Set-Cookie') === 0) {
                $response->headers->setCookie(\Symfony\Component\HttpFoundation\Cookie::fromString($value));
            } else {
                $response->headers->set($name, $value);
            }
        }

        $this->clearNativeHeaders();
        http_response_code(200);

        return $response;
    }

    private function copyNativeHeadersTo(Response $response): void
    {
        foreach (headers_list() as $headerLine) {
            if (!str_contains($headerLine, ':')) continue;
            [$name, $value] = explode(':', $headerLine, 2);
            $name = trim($name);
            $value = trim($value);
            if (strcasecmp($name, 'Set-Cookie') === 0) {
                $response->headers->setCookie(\Symfony\Component\HttpFoundation\Cookie::fromString($value));
            } elseif (strcasecmp($name, 'Location') !== 0) {
                $response->headers->set($name, $value);
            }
        }
    }

    private function clearNativeHeaders(): void
    {
        if (!headers_sent()) {
            header_remove();
        }
    }
}
