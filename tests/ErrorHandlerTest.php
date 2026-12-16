<?php

declare(strict_types=1);

namespace Tests;

use JulienLinard\Router\ErrorHandler;
use JulienLinard\Router\Router;
use JulienLinard\Router\Request;
use PHPUnit\Framework\TestCase;

class ErrorHandlerTest extends TestCase
{
  private string $viewsDir;

  protected function setUp(): void
  {
    ErrorHandler::reset();
    unset($_SERVER['HTTP_ACCEPT'], $_SERVER['CONTENT_TYPE'], $_SERVER['REQUEST_URI']);

    $this->viewsDir = sys_get_temp_dir() . '/php-router-error-views-' . uniqid('', true);
    mkdir($this->viewsDir . '/errors', 0755, true);
  }

  protected function tearDown(): void
  {
    ErrorHandler::reset();
    unset($_SERVER['HTTP_ACCEPT'], $_SERVER['CONTENT_TYPE'], $_SERVER['REQUEST_URI']);

    $errorFile = $this->viewsDir . '/errors/404.html.php';
    if (is_file($errorFile)) {
      unlink($errorFile);
    }
    if (is_dir($this->viewsDir . '/errors')) {
      rmdir($this->viewsDir . '/errors');
    }
    if (is_dir($this->viewsDir)) {
      rmdir($this->viewsDir);
    }
  }

  public function testCustomErrorViewIsUsedWhenConfigured(): void
  {
    file_put_contents(
      $this->viewsDir . '/errors/404.html.php',
      '<html><body class="bg-gray-100">Custom 404 <?= (int) $code ?> — <?= htmlspecialchars($title) ?></body></html>'
    );

    ErrorHandler::setViewsPath($this->viewsDir);

    if (!defined('APP_DEBUG')) {
      define('APP_DEBUG', true);
    }

    $router = new Router();
    $response = $router->handle(new Request('/missing-page', 'GET'));

    $this->assertSame(404, $response->getStatusCode());
    $this->assertStringContainsString('Custom 404 404', $response->getContent());
    $this->assertStringContainsString('bg-gray-100', $response->getContent());
    $this->assertStringNotContainsString('cdn.jsdelivr.net', $response->getContent());
  }

  public function testJsonPreferredForApiPathsEvenWithViews(): void
  {
    file_put_contents(
      $this->viewsDir . '/errors/404.html.php',
      '<html>should-not-render</html>'
    );
    ErrorHandler::setViewsPath($this->viewsDir);
    $_SERVER['REQUEST_URI'] = '/api/unknown';

    $response = ErrorHandler::handleNotFound();

    $this->assertSame(404, $response->getStatusCode());
    $payload = json_decode($response->getContent(), true);
    $this->assertIsArray($payload);
    $this->assertSame('Not Found', $payload['error'] ?? null);
  }

  public function testFallbackHtmlHasNoExternalCdn(): void
  {
    if (!defined('APP_DEBUG')) {
      define('APP_DEBUG', true);
    }

    $response = ErrorHandler::handleNotFound();

    $this->assertSame(404, $response->getStatusCode());
    $this->assertStringContainsString('Page non trouvée', $response->getContent());
    $this->assertStringNotContainsString('cdn.jsdelivr.net', $response->getContent());
    $this->assertStringNotContainsString('bootstrap', strtolower($response->getContent()));
  }
}
