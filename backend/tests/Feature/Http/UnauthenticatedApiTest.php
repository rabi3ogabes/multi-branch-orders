<?php

it('answers a signed-out API call with 401 JSON, even without a JSON Accept header', function () {
    $this->get('/api/v1/me/rewards')
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Please sign in to continue.');

    $this->getJson('/api/v1/me/stamps')->assertUnauthorized();
});
