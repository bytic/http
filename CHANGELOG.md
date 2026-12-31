# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

#### Symfony front controller support
- `Kernel` implements Symfony's `TerminableInterface`, so `symfony/runtime` calls `terminate()` after sending the response
- `Kernel::handle()` accepts a plain HttpFoundation request and converts it to a ByTIC request
- Added `Request::createFromBase()` to build a ByTIC request from any HttpFoundation request

#### Symfony controllers
- Routes with a `_controller` call it after the existing middleware, with the `kernel.controller`,
  `kernel.controller_arguments` and `kernel.view` events
- ByTIC controllers get the same events and arguments, with a version of `bytic/dispatcher` that supports it
- `forward()` in ByTIC controllers is a sub-request, as in Symfony
- With `bytic/orm` 2.2, controllers can ask for a record of the route: `show(Post $post)`
- Fixed `ArgumentResolver`, which could not be loaded because it extended a final class of Symfony

#### Event System (Symfony-compliant)
- Added Symfony EventDispatcher integration to HTTP Kernel
- Implemented kernel event classes:
  - `RequestEvent` - Early request processing, can short-circuit with response
  - `ResponseEvent` - Modify response before sending
  - `ExceptionEvent` - Handle exceptions and create error responses
  - `TerminateEvent` - Execute cleanup after response is sent
  - `ControllerEvent` - Filter/modify controller callable
  - `ViewEvent` - Handle non-Response controller returns
  - `FinishRequestEvent` - Clean up after request processing
- Added `KernelEvents` constants class with event name definitions
- Added `HasEventDispatcher` trait for event dispatching capabilities
- Event dispatching now runs alongside existing middleware (backward compatible)

#### Request Handling
- Added `RequestStack` for tracking main and sub-requests
- Added `HasRequestStack` trait for request stack management
- Implemented proper request lifecycle with push/pop semantics
- Request stack integrated into kernel handle() method

#### Controller Resolution
- Added `ControllerResolver` following Symfony conventions
- Added `ArgumentResolver` for resolving controller dependencies
- Added `HasControllerResolver` trait for controller resolution capabilities
- Support for Symfony-style `_controller` request attribute

#### Middleware Management
- Implemented middleware group registration (`middlewareGroup()`)
- Implemented route middleware registration (`routeMiddleware()`)
- Added methods to retrieve middleware groups and route middleware
- Middleware groups are now properly organized (web, api, etc.)

#### Example Event Subscribers
- `ResponseHeadersSubscriber` - Example for adding custom response headers
- `ExceptionSubscriber` - Example for handling exceptions via events

#### Documentation & Examples
- Updated README with comprehensive feature list and usage examples
- Added MIGRATION.md guide for migrating from PSR-15 to Symfony events
- Created example files:
  - `examples/basic-kernel.php` - Basic kernel usage with events
  - `examples/middleware-groups.php` - Organizing middleware
  - `examples/exception-handling.php` - Event-based exception handling

#### Tests
- Added `RequestEventTest` - Tests for request event functionality
- Added `ResponseEventTest` - Tests for response event functionality
- Added `ExceptionEventTest` - Tests for exception event functionality

### Fixed

- JSON error responses no longer crash with a `TypeError`
- Unknown routes return 404 and wrong HTTP methods return 405, instead of 500
- Added the documented `symfony_request()` helper, which was missing
- The Whoops debug page no longer shows response headers in its body
- `Kernel::handle()` throws the exception when `$catch` is false, as Symfony does

### Changed

#### Kernel events
- The kernel dispatches Symfony's own event objects, so listeners from Symfony bundles work.
  The classes in `Nip\Http\Kernel\Event` are now aliases of the Symfony ones. Listeners keep working, but code that
  creates these events must use the Symfony constructors, and `isMasterRequest()` is gone (use `isMainRequest()`).
- The kernel uses the `event_dispatcher` and `request_stack` services of the container when there are any
- `KernelEvents::FINISH_REQUEST` is now dispatched

#### Kernel Lifecycle
- Enhanced `Kernel::handle()` to dispatch REQUEST, RESPONSE events
- Enhanced `Kernel::terminate()` to dispatch TERMINATE event
- Updated exception handling to dispatch EXCEPTION event
- Added `filterResponse()` method for response event dispatching
- Added `handleThrowable()` method for exception event dispatching
- Request stack integration with automatic push/pop in handle()

#### Code Quality
- Fixed deprecated `MASTER_REQUEST` constant usage (now uses `MAIN_REQUEST`)
- Improved PHPDoc comments across all classes
- Clarified FinishRequestEvent documentation
- Removed external framework dependencies from examples

### Deprecated

- `RequestStack::getMasterRequest()` - Use `getMainRequest()` instead

### Backward Compatibility

All existing PSR-15 middleware continues to work without changes. The kernel executes:
1. REQUEST event
2. Middleware stack (existing behavior)
3. RESPONSE event
4. TERMINATE event

This allows gradual migration from middleware to event subscribers.

## Architecture

The new architecture follows Symfony's kernel flow:

```
Request → REQUEST Event
       → Middleware Stack (backward compatible)
       → RESPONSE Event
       → Response
       → TERMINATE Event
```

Exception flow:

```
Exception → EXCEPTION Event
         → Response
         → RESPONSE Event
         → Response
```

## Migration Path

Users can migrate gradually:
1. Keep existing PSR-15 middleware working
2. Add new features as event subscribers
3. Migrate middleware to events over time
4. Both systems work simultaneously

See MIGRATION.md for detailed migration guide.
