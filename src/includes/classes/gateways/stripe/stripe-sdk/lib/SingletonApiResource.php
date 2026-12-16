<?php

namespace S2MemberPro\Stripe;

abstract class SingletonApiResource extends ApiResource
{
    public static function classUrl()
    {
        // Replace dots with slashes for namespaced resources, e.g. if the object's name is
        // "foo.bar", then its URL will be "/v1/foo/bar".

        $base = \str_replace('.', '/', static::OBJECT_NAME);

        return "/v1/{$base}";
    }

    public function instanceUrl()
    {
        return static::classUrl();
    }
}
