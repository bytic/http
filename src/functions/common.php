<?php

if (!function_exists('request')) {
    /**
     * Get an instance of the current request or an input item from the request.
     *
     * @param array|string $key
     * @param mixed $default
     * @return Nip\Request|string|array
     */
    function request($key = null, $default = null)
    {
        $request = Nip\Utility\Container::get('request');
        if (is_null($key)) {
            return $request;
        }
        $value = $request->get($key);

        return $value ? $value : $default;
    }
}

if (!function_exists('symfony_request')) {
    /**
     * Get the Symfony request behind the current request, or behind the given one.
     */
    function symfony_request(
        Nip\Http\Request\BaseRequest|Symfony\Component\HttpFoundation\Request|null $request = null
    ): Symfony\Component\HttpFoundation\Request {
        return Nip\Http\Utility\Request::ensureSymfony($request ?? request());
    }
}
