<?php

it('returns a successful response on health and home routes', function () {
    $this->get('/up')->assertOk();
    $this->withoutVite()->get('/')->assertOk();
});
