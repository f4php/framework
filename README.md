# About

This is F4, a lightweight PHP/PostgreSQL-based web application development framework.

Recipes for F4 and its packages are at [f4php.org](https://f4php.org/).

# Quick start

To quickly start a new application, you should refer to [f4php/f4](https://github.com/f4php/f4) package, which works as a self-documented skeletal application.

In order to create your own project using [composer](https://getcomposer.org/), use the following command:

```
composer create-project f4php/f4
```

and then follow [official documentation](https://github.com/f4php/f4).

# Developer's guide

## Introduction

F4 is a very lightweight framework, it provides a developer with minimal web app infrastructure and tries its best to let you focus on application-specific logic.

## Architecture

F4 framework architecture includes several key elements, but most of the developer-facing features are documented in [f4php/f4](https://github.com/f4php/f4). If you just want to try coding with F4, definitely start there.

The main feature that is not documented elsewhere is the bootstrap process, which is described below.

### F4\Loader and F4\Core

F4's core philosophy, similar to other PHP framworks, is based on the idea that it controls (or takes over) the processing of any incoming HTTP request,
and allows app developer to focus on a (mostly) declarative description of how the to handle the request.

F4 uses its own bootstrap process to initialize itself and collect any app-specific information (coming in the form of `Module`'s') before passing 
instances of `Request` and `Response` to app-specific `Route`'s. It also provides a flexible PostgreSQL-compatible database query builder as a `DB` class.

Code below is the only part that is placed in a web server root folder (`public/index.php` by default).

Each bootstrap phase supports custom handlers that allow low-level intervention. It is highly unlikely that your project would ever require this feature, but it's there if you need it.

```php
<?php

declare(strict_types=1);

use F4\Loader;
use F4\Core;

error_reporting(error_level: E_ALL & ~E_DEPRECATED);

require_once __DIR__.'/../vendor/autoload.php';

Loader::setPath(path: __DIR__ . '/../');
// Loader::setAssetPath(path: __DIR__ . '/assets/');
Loader::loadEnvironmentConfig(environments: [($_SERVER['F4_ENVIRONMENT']??null)?:'local', 'default']);

(new Core(/*
        $alternativeCoreApiProxyClassName,
        $alternativeRouterClassName,
        $alternativeDebuggerClassName,
    */))
    ->setUpRequestResponse(
        /*
        function($defaultHandler) {
            // This place is for dirty hacks only, please refer to class structure for better customization options
            // $this refers to Core instance
            $defaultHandler();
        }
    */)
    ->setUpEnvironment(
        /*
        function($defaultHandler) {
            // This place is for dirty hacks only, please refer to class structure for better customization options
            // $this refers to Core instance
            $defaultHandler();
        }
    */)
    ->setUpLocalizer(
        /*
        function($defaultHandler) {
            // This place is for dirty hacks only, please refer to class structure for better customization options
            // $this refers to Core instance
            $defaultHandler();
        }
    */)
    ->setUpEmitter(
        /*
        function($defaultHandler) {
            // This place is for dirty hacks only, please refer to class structure for better customization options
            // $this refers to Core instance
            $defaultHandler();
        }
    */)
    ->registerModules(/*
        function($defaultHandler) {
            // This place is for dirty hacks only, please refer to class structure for better customization options
            // $this refers to Core instance
            $defaultHandler();
        }
    */)
    ->processRequest(/*
        function($defaultHandler) {
            // This place is for dirty hacks only, please refer to class structure for better customization options
            // $this refers to Core instance
            $defaultHandler();
        }
    */)
    ->emitResponse(/*
        function($defaultHandler) {
            // This place is for dirty hacks only, please refer to class structure for better customization options
            // $this refers to Core instance
            $defaultHandler();
        }
    */)
    ->restoreEnvironment(/*
        function($defaultHandler) {
            // This place is for dirty hacks only, please refer to class structure for better customization options
            // $this refers to Core instance
            $defaultHandler();
        }
    */)
    ;
```

This bootstrap sequence is mostly self-explanatory, and contains the following steps:

1) Setting Loader base path
2) Locating and loading main configuration file based on "environment"
   1) The list of environments is defined in `composer.json`
   2) Selection of a specific environment for each request is based on `F4_ENVIRONMENT` process environment variable, which may come a bit confusing at first, but this gives DevOps engineers a way to control how F4 boots in a specific environment
   3) Default environments names of 'local' and 'default' are used, in that particular order of preference, if `F4_ENVIRONMENT` is not set
   4) Failure to locate and load the main configuration file will prevent F4 from bootstrapping, and will result in a fatal error
3) Creating a new instance of Core class
4) Instantiating and initializing internal Request and Response objects based on actual request data
5) Setting up code runtime environment like output buffer caching, custom exception handlers, internal multibyte encoding, timezone etc.
6) Setting up localizer
6) Setting up response emitter relevant to the request
7) Registering modules. All app-specific code is registered at this stage, but isn't run just yet
8) Request is processed (we can also say 'routed') to app-specific code, executing all applicable middleware and a matching route handler, if any
9) Response is emitted to the request initiator (normally, a web browser, but running in CLI is also possible)
10) Code runtime environment is cleaned up

Custom intervention in the bootstrap process is not recommended. All of the developer-facing features needed to handle a web request, such as routing, parameter validation, header management etc. are provided via F4's Core API and can be used inside Modules.

Such an intervention may be required hoewever if, for example, exotic third-party software needs to be initialized / configured at a certain stage and made available to other parts of the code.

Once again, normal operation does not require any developer intervention in the bootstrap process.

### Sessions

F4 starts an app-wide session from the `SESSION_*` constants of the configuration file. A route group or a route may use a session of its own: a different store, cookie name or cookie parameters, or no session at all.

```php
use F4\Core\NullSessionHandler;
use F4\Core\Route;
use F4\Core\RouteGroup;
use F4\Core\SessionHandler;

$f4->addRouteGroup(
    RouteGroup::withRoutes(
        Route::get('/status', fn() => 'ok')->setSessionHandler(null), // sessionless
        Route::get('/profile', fn() => $f4->getSessionHandler()->get('user')),
    )
    ->setPathPrefix('/api')
    ->setSessionHandler(new SessionHandler(storage: new RedisSessionHandler(), name: 'API_SID'))
);
```

`setSessionHandler()` accepts:

- an instance of `F4\Core\SessionHandler`, or any class implementing `F4\Core\SessionHandlerInterface`;
- any plain PHP `\SessionHandlerInterface`, such as a third-party store, which is wrapped in `SessionHandler` with the default cookie settings;
- a class name of either of the above, instantiated without arguments;
- `null`, which makes the scope sessionless. `NullSessionHandler::class` does the same.

`SessionHandler` takes an optional `storage:` save handler, a cookie `name:`, and cookie `parameters:` (`lifetime`, `path`, `domain`, `secure`, `httponly`, `samesite`). Anything left out comes from the configuration file. Other session settings, such as `gc_maxlifetime` or `use_strict_mode`, come from `php.ini` and apply to every session. Without `storage:` it uses PHP's native store (`files`, `redis` and so on). To build your own store, either pass it as `storage:` or extend `F4\Core\SessionHandler`. Do not extend PHP's `\SessionHandler`.

To replace the app-wide session, call `$f4->setSessionHandler(...)` before the session is started. `$f4->getSessionHandler()` always returns the handler of the session that is live at that point.

PHP has one live session at a time. `F4\SessionRuntime` manages switching between the app, route group and route sessions. The router and route group select which handler to use. The runtime saves the previous session, clears its data from memory, and opens the selected session. On exit, the runtime closes the selected session and reopens the previous one. Router-level middleware uses the app session.

`SESSION_HANDLERS_HIERARCHY` sets how a route group's handler and a route's handler combine:

- `false` (the default) opens at most one session in addition to the app session. When a route specifies a handler, its session wraps the route and the group's middleware uses the app session. A route without an override inherits the group session.
- `true` opens the group and route sessions wherever both handlers are configured. The group session wraps the group, and the route session wraps the route. A route without an override inherits the group session.

Notes:

- Give each session its own cookie `name`. Two sessions with the same name read the same session id.
- On a request that switches sessions, PHP sends `Set-Cookie` again for each session involved. The ids are unchanged.
- Get the session handler with `$f4->getSessionHandler()` where you use it, and never keep it across scopes, for example in a module property. A kept reference to the app-wide handler, used inside a route with its own session, cannot be detected in general: an F4 `SessionHandler` refuses to start while another session is live, but a custom handler may silently read or write the route's session.
- A session scope includes its `before()`, `after()` and `on()` callbacks. An unhandled route error reaches the enclosing scope after its session has been restored.
- If a session fails to start, save or reopen when F4 switches sessions, a `F4\Core\Exception\SessionRuntimeException` is thrown. The failure affects only its own scope: the failed session's unsaved changes are dropped, the session below is restored, and the exception reaches the enclosing `on()` handlers like any other error. A route whose session fails to start does not run. Failures in `regenerate()` or `reset()` throw a `RuntimeException` and leave the session open.
- Never call `session_set_save_handler()` directly. F4 registers handlers itself, and relies on PHP's native store being the one configured in `php.ini`.
- When `SESSION_ENABLED` is `false`, the app-wide session is a `NullSessionHandler`. Reading it returns nothing and writing to it stores nothing.

### Middleware

Middleware runs at three levels: app-wide (`$f4->before()` / `$f4->after()`), route group, and route. A request passes inward through each `before()`, then the route handler, then outward through each `after()`.

What `before()` returns decides what happens next:

- a `RequestInterface` replaces the request for everything inside that level. App-wide middleware that changes the request causes the route to be matched again;
- a `ResponseInterface` short-circuits: the response replaces the current one, and everything inside that level is skipped, including the route handler and that level's own `after()`. The `after()` of every enclosing level still runs;
- anything else is ignored, and processing continues with the same request.

| `before()` returns a response at | Skipped | Still runs |
|---|---|---|
| app level | routing, group, route, handler, app `after()` | — |
| route group | route, handler, group `after()` | app `after()` |
| route | handler, route `after()` | group and app `after()` |

```php
RouteGroup::withRoutes(/* ... */)
    ->setPathPrefix('/admin')
    ->before(fn ($request, $response) => match (isAdmin()) {
        true => null,
        default => $response->withStatus(302)->withHeader('Location', '/login'),
    });
```

Notes:

- `before()` is for request and response processing. Route parameters are validated after the route's `before()` and immediately before the handler, so `before()` sees raw parameters only: `$request->getParameters()` holds them as extracted from the path and query, with path types such as `{id:int}` applied, and `$request->getValidatedParameters()` is still empty. As a result, a `before()` that rejects a request answers before any validator attribute runs and before any validation error is raised. If `before()` returns a new request, its parameters are extracted again and validated once.
- `before()` receives the current response as its second argument. Returning it, even unchanged, short-circuits the request. Return `null` to continue.
- Build a short-circuit response from the response passed in rather than `new Response()`: the passed-in response carries the negotiated response format.
- Because enclosing `after()` callbacks always run, app-wide response policies, such as security or cache headers, also apply to short-circuited responses from route groups and routes. An app-level `before()` that short-circuits must apply such policies itself.
- The `AFTER_*_REQUEST_MIDDLEWARE` hook of the short-circuiting level still fires; routing hooks of the skipped levels do not.

## Tests and static analysis

F4 framework package contains unit tests and supports static code analysis with phpstan, using the following commands:

```
composer run test
```
```
composer run stan
```

