<?php

declare(strict_types=1);

namespace JulienLinard\Router;

class ErrorHandler
{
  private static ?string $viewsPath = null;

  /**
   * Définit le dossier des vues applicatives (ex: .../views).
   * Si `errors/{code}.html.php` existe, il est utilisé à la place de la page par défaut.
   */
  public static function setViewsPath(?string $viewsPath): void
  {
    self::$viewsPath = $viewsPath !== null && $viewsPath !== ''
      ? rtrim($viewsPath, "/\\")
      : null;
  }

  /**
   * Réinitialise l'état statique (tests / isolation).
   */
  public static function reset(): void
  {
    self::$viewsPath = null;
  }

  /**
   * Vérifie si le mode debug est activé
   */
  private static function isDebugMode(): bool
  {
    return defined('APP_DEBUG') && constant('APP_DEBUG') === true;
  }

  /**
   * Indique si la réponse doit être du JSON (API).
   */
  private static function wantsJson(): bool
  {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';

    if (str_contains($contentType, 'application/json')) {
      return true;
    }

    if (str_contains($accept, 'application/json') && !str_contains($accept, 'text/html')) {
      return true;
    }

    $requestUri = $_SERVER['REQUEST_URI'] ?? '';
    $path = parse_url($requestUri, PHP_URL_PATH) ?? $requestUri;

    return is_string($path) && str_starts_with($path, '/api');
  }

  public static function handleNotFound(): Response
  {
    $title = 'Page non trouvée';
    $message = 'La page demandée n\'existe pas.';

    if (self::wantsJson()) {
      return Response::json(['error' => 'Not Found'], 404);
    }

    $fromView = self::renderFromView(404, $title, $message);
    if ($fromView !== null) {
      return $fromView;
    }

    // HTML en debug ; JSON en prod sans vue (compatibilité API historique)
    if (!self::isDebugMode()) {
      return Response::json(['error' => 'Not Found'], 404);
    }

    return self::renderErrorPage($title, $message, 404);
  }

  public static function handleServerError(\Throwable $e): Response
  {
    error_log(sprintf(
      "Server Error: %s\nFile: %s:%d\nStack trace:\n%s",
      $e->getMessage(),
      $e->getFile(),
      $e->getLine(),
      $e->getTraceAsString()
    ));

    $title = 'Erreur serveur';
    $message = self::isDebugMode() ? $e->getMessage() : 'Une erreur est survenue.';
    $file = self::isDebugMode() ? $e->getFile() : null;
    $line = self::isDebugMode() ? $e->getLine() : null;
    $trace = self::isDebugMode() ? $e->getTraceAsString() : null;

    if (self::wantsJson()) {
      return Response::json(['error' => 'Internal Server Error'], 500);
    }

    $fromView = self::renderFromView(500, $title, $message, $file, $line, $trace);
    if ($fromView !== null) {
      return $fromView;
    }

    if (self::isDebugMode()) {
      return self::renderErrorPage($title, $message, 500, $file, $line, $trace);
    }

    return Response::json(['error' => 'Internal Server Error'], 500);
  }

  /**
   * Charge views/errors/{code}.html.php si disponible.
   */
  private static function renderFromView(
    int $code,
    string $title,
    string $message,
    ?string $file = null,
    ?int $line = null,
    ?string $trace = null
  ): ?Response {
    if (self::$viewsPath === null) {
      return null;
    }

    $errorViewPath = self::$viewsPath
      . DIRECTORY_SEPARATOR
      . 'errors'
      . DIRECTORY_SEPARATOR
      . $code
      . '.html.php';

    if (!is_file($errorViewPath)) {
      return null;
    }

    ob_start();
    try {
      $errors = [];
      require $errorViewPath;
      $html = (string) ob_get_clean();
    } catch (\Throwable $e) {
      ob_end_clean();
      error_log('Error view rendering failed: ' . $e->getMessage());
      return null;
    }

    return new Response($code, $html, ['Content-Type' => 'text/html; charset=utf-8']);
  }

  private static function renderErrorPage(
    string $title,
    string $message,
    int $code = 500,
    ?string $file = null,
    ?int $line = null,
    ?string $trace = null
  ): Response {
    $html = self::getErrorPageHtml($title, $message, $code, $file, $line, $trace);
    return new Response($code, $html, ['Content-Type' => 'text/html; charset=utf-8']);
  }

  /**
   * Page d'erreur de secours (inline CSS, sans CDN externe).
   */
  private static function getErrorPageHtml(
    string $title,
    string $message,
    int $code,
    ?string $file,
    ?int $line,
    ?string $trace
  ): string {
    $fileDisplay = $file ? htmlspecialchars($file, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : 'N/A';
    $lineDisplay = $line !== null ? htmlspecialchars((string) $line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : 'N/A';
    $traceDisplay = $trace
      ? '<div class="error-details"><h2>Stack trace</h2><pre>'
        . htmlspecialchars($trace, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
        . '</pre></div>'
      : '';
    $titleEscaped = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $messageEscaped = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Erreur {$code} - {$titleEscaped}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.25rem;
            font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            color: #1f2937;
            background: #f3f4f6;
        }
        .error-card {
            width: min(100%, 42rem);
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 0.75rem;
            box-shadow: 0 10px 25px rgb(15 23 42 / 0.08);
            overflow: hidden;
        }
        .error-header {
            padding: 1rem 1.25rem;
            background: #1d4ed8;
            color: #fff;
            font-size: 1.125rem;
            font-weight: 700;
        }
        .error-body { padding: 1.5rem; }
        .error-code {
            margin: 0 0 0.5rem;
            font-size: 3rem;
            line-height: 1;
            font-weight: 800;
            color: #1d4ed8;
        }
        .error-message {
            margin: 0 0 1.25rem;
            padding: 0.875rem 1rem;
            background: #f9fafb;
            border-left: 0.25rem solid #2563eb;
            border-radius: 0.25rem;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .error-details { margin-top: 1.25rem; }
        .error-details h2 {
            margin: 0 0 0.5rem;
            font-size: 0.95rem;
            color: #374151;
        }
        .error-details pre {
            margin: 0;
            max-height: 20rem;
            overflow: auto;
            padding: 0.875rem;
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 0.5rem;
            font-size: 0.75rem;
        }
        .file-path { color: #6b7280; font-size: 0.875rem; }
        .line-number { color: #dc2626; font-weight: 700; }
        .actions { margin-top: 1.25rem; display: flex; gap: 0.75rem; flex-wrap: wrap; }
        .actions a {
            display: inline-block;
            padding: 0.55rem 1rem;
            border-radius: 0.5rem;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.875rem;
        }
        .actions a.primary { background: #2563eb; color: #fff; }
        .actions a.secondary { background: #e5e7eb; color: #111827; }
    </style>
</head>
<body>
    <div class="error-card">
        <div class="error-header">Erreur {$code} — {$titleEscaped}</div>
        <div class="error-body">
            <p class="error-code">{$code}</p>
            <div class="error-message">{$messageEscaped}</div>
            <div class="error-details">
                <h2>Fichier</h2>
                <div class="file-path">
                    <strong>{$fileDisplay}</strong>
                    <span class="line-number"> (ligne {$lineDisplay})</span>
                </div>
            </div>
            {$traceDisplay}
            <div class="actions">
                <a class="primary" href="javascript:history.back()">Retour</a>
                <a class="secondary" href="/">Accueil</a>
            </div>
        </div>
    </div>
</body>
</html>
HTML;
  }
}
