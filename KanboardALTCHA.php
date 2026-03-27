<?php

namespace Kanboard\Plugin\KanboardALTCHA;

use Kanboard\Core\Plugin\Base;

class Plugin extends Base
{
    public function initialize()
    {
        $this->template->hook->attach('template:login:form', 'KanboardALTCHA:login_form');

        // Override the core AuthController with our ALTCHA-aware version.
        // This uses Kanboard's DI container so the override is applied
        // consistently across all routes that resolve AuthController.
        $this->container['AuthController'] = $this->container->factory(function ($c) {
            return new AuthController($c);
        });
    }

    public function getPluginName()
    {
        return 'ALTCHA for Kanboard';
    }

    public function getPluginDescription()
    {
        return 'Integrates ALTCHA proof-of-work antispam into the Kanboard login form.';
    }

    public function getPluginAuthor()
    {
        return 'Christefano Reyes';
    }

    public function getPluginVersion()
    {
        return '1.1.0';
    }

    public function getPluginHomepage()
    {
        return 'https://github.com/christefano/KanboardALTCHA';
    }
}
