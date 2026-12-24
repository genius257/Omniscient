<?php

use App\Services\Tmdb\TmdbKeyVerifier;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
});

test('sends a v3 API key as a query parameter', function () {
    Http::fake(['api.themoviedb.org/3/configuration*' => Http::response(['images' => []])]);

    $error = app(TmdbKeyVerifier::class)->verify('0123456789abcdef');

    expect($error)->toBeNull();
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.themoviedb.org/3/configuration?api_key=0123456789abcdef'
        && ! $request->hasHeader('Authorization'));
});

test('sends a v4 read access token as a bearer token', function () {
    Http::fake(['api.themoviedb.org/3/configuration*' => Http::response(['images' => []])]);

    $error = app(TmdbKeyVerifier::class)->verify('eyJhbGciOiJIUzI1NiJ9.e30.signature');

    expect($error)->toBeNull();
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.themoviedb.org/3/configuration'
        && $request->hasHeader('Authorization', 'Bearer eyJhbGciOiJIUzI1NiJ9.e30.signature'));
});
