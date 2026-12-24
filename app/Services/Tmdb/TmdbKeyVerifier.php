<?php

namespace App\Services\Tmdb;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Checks a TMDB credential before it is saved. Accepts a v3 API key or a v4 read access token.
 */
class TmdbKeyVerifier
{
    /**
     * @return string|null an error message, or null when the key works
     */
    public function verify(string $key): ?string
    {
        $request = Http::acceptJson()->timeout(10);

        $request = str_starts_with($key, 'eyJ')
            ? $request->withToken($key)
            : $request->withQueryParameters(['api_key' => $key]);

        try {
            $response = $request->get('https://api.themoviedb.org/3/configuration');
        } catch (ConnectionException) {
            return 'TMDB could not be reached. Check the network connection and try again.';
        }

        return $response->successful() ? null : 'TMDB did not accept this API key.';
    }
}
