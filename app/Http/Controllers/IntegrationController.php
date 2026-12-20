<?php

namespace App\Http\Controllers;

use App\Models\SocialConnection;
use App\Services\Facebook\FacebookGraph;
use App\Services\Facebook\FacebookGraphException;
use App\Services\Threads\ThreadsApi;
use App\Services\Threads\ThreadsApiException;
use App\Services\YouTube\YouTubeApi;
use App\Services\YouTube\YouTubeApiException;
use App\Services\Zernio\ZernioApi;
use App\Services\Zernio\ZernioApiException;
use App\Services\Zernio\ZernioTikTokConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\View\View;

class IntegrationController extends Controller
{
    private const PENDING_PAGES_KEY = 'facebook_pending_pages';

    public function index(Request $request, FacebookGraph $graph, ThreadsApi $threadsApi, YouTubeApi $youtubeApi, ZernioApi $zernioApi): View
    {
        $pending = $this->pendingPages($request);

        return view('integrations.index', [
            'facebook' => SocialConnection::query()->where('provider', 'facebook')->first(),
            'instagram' => SocialConnection::query()->where('provider', 'instagram')->first(),
            'threads' => SocialConnection::query()->where('provider', 'threads')->first(),
            'youtube' => SocialConnection::query()->where('provider', 'youtube')->first(),
            'tiktok' => SocialConnection::query()->where('provider', 'tiktok')->first(),
            'zernioConfigured' => $zernioApi->isConfigured(),
            'youtubeConfigured' => $youtubeApi->isConfigured(),
            'youtubeRedirectUri' => $youtubeApi->redirectUri(),
            'threadsConfigured' => $threadsApi->isConfigured(),
            'threadsRedirectUri' => $threadsApi->redirectUri(),
            'facebookConfigured' => $graph->isConfigured(),
            'redirectUri' => $graph->redirectUri(),
            'pendingPages' => array_map(fn (array $page): array => ['id' => $page['id'], 'name' => $page['name']], $pending),
        ]);
    }

    public function facebookRedirect(Request $request, FacebookGraph $graph): RedirectResponse
    {
        if (! $graph->isConfigured()) {
            return redirect()->route('integrations.index')->with('error', 'Faltan FACEBOOK_APP_ID y FACEBOOK_APP_SECRET en el entorno privado.');
        }

        $request->session()->put('facebook_oauth_state', $state = Str::random(40));

        return redirect()->away($graph->authorizationUrl($state));
    }

    public function facebookCallback(Request $request, FacebookGraph $graph): RedirectResponse
    {
        $expected = (string) $request->session()->pull('facebook_oauth_state', '');

        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect()->route('integrations.index')->with('error', 'Facebook no autorizó la conexión. Puedes intentarlo de nuevo.');
        }

        if ($expected === '' || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect()->route('integrations.index')->with('error', 'La solicitud de conexión no es válida o expiró. Inténtalo de nuevo.');
        }

        try {
            $userToken = $graph->userToken((string) $request->query('code'));
            $pages = $graph->pages($userToken) ?: $graph->authorizedPages($userToken);
        } catch (FacebookGraphException $exception) {
            return redirect()->route('integrations.index')->with('error', $exception->getMessage());
        }

        if ($pages === []) {
            return redirect()->route('integrations.index')->with('error', 'Meta no devolvió ninguna página para publicar. '.$graph->diagnose($userToken));
        }

        $request->session()->put(self::PENDING_PAGES_KEY, Crypt::encryptString(json_encode($pages)));

        return redirect()->route('integrations.index')->with('status', 'Elige la página donde se publicará.');
    }

    public function facebookSelect(Request $request, FacebookGraph $graph): RedirectResponse
    {
        $data = $request->validate(['page_id' => ['required', 'string', 'max:64']]);
        $page = collect($this->pendingPages($request))->firstWhere('id', $data['page_id']);

        if (! $page) {
            return redirect()->route('integrations.index')->with('error', 'La selección expiró. Conecta Facebook otra vez.');
        }

        try {
            $info = $graph->tokenInfo($page['access_token']);
        } catch (FacebookGraphException) {
            $info = ['expires_at' => null, 'scopes' => []];
        }

        SocialConnection::query()->updateOrCreate(['provider' => 'facebook'], [
            'external_id' => $page['id'],
            'name' => $page['name'],
            'access_token' => $page['access_token'],
            'scopes' => $info['scopes'],
            'expires_at' => $info['expires_at'] ? CarbonImmutable::createFromTimestampUTC($info['expires_at']) : null,
            'status' => 'active',
            'last_error' => null,
            'connected_by' => $request->user()->id,
        ]);

        $request->session()->forget(self::PENDING_PAGES_KEY);

        $instagram = $this->linkInstagram($graph, $page, $info, $request->user()->id);

        return redirect()->route('integrations.index')->with('status', 'Facebook conectado a la página '.$page['name'].'. '.$instagram.' No se publicó nada.');
    }

    public function facebookDisconnect(): RedirectResponse
    {
        SocialConnection::query()->whereIn('provider', ['facebook', 'instagram'])->delete();

        return redirect()->route('integrations.index')->with('status', 'Facebook e Instagram desconectados y tokens eliminados.');
    }

    public function youtubeRedirect(Request $request, YouTubeApi $youtube): RedirectResponse
    {
        if (! $youtube->isConfigured()) {
            return redirect()->route('integrations.index')->with('error', 'Faltan las credenciales de Google en el entorno privado.');
        }

        $request->session()->put('youtube_oauth_state', $state = Str::random(40));

        return redirect()->away($youtube->authorizationUrl($state));
    }

    public function youtubeCallback(Request $request, YouTubeApi $youtube): RedirectResponse
    {
        $expected = (string) $request->session()->pull('youtube_oauth_state', '');

        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect()->route('integrations.index')->with('error', 'Google no autorizó la conexión con YouTube. Puedes intentarlo de nuevo.');
        }

        if ($expected === '' || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect()->route('integrations.index')->with('error', 'La solicitud de conexión no es válida o expiró. Inténtalo de nuevo.');
        }

        try {
            $token = $youtube->connect((string) $request->query('code'));
            $channel = $youtube->channel($token['access_token']);
        } catch (YouTubeApiException $exception) {
            return redirect()->route('integrations.index')->with('error', $exception->getMessage());
        }

        SocialConnection::query()->updateOrCreate(['provider' => 'youtube'], [
            'external_id' => $channel['id'],
            'name' => $channel['title'],
            'access_token' => $token['refresh_token'],
            'scopes' => $token['scopes'],
            'expires_at' => null,
            'status' => 'active',
            'last_error' => null,
            'connected_by' => $request->user()->id,
        ]);

        return redirect()->route('integrations.index')->with('status', 'YouTube conectado al canal '.$channel['title'].'. No se publicó nada.');
    }

    public function youtubeDisconnect(): RedirectResponse
    {
        SocialConnection::query()->where('provider', 'youtube')->delete();

        return redirect()->route('integrations.index')->with('status', 'YouTube desconectado y permiso eliminado.');
    }

    public function tiktokRedirect(Request $request, ZernioApi $zernio, ZernioTikTokConnection $tiktok): RedirectResponse
    {
        if (! $zernio->isConfigured()) {
            return redirect()->route('integrations.index')->with('error', 'Faltan ZERNIO_API_KEY y ZERNIO_PROFILE_ID en el entorno privado.');
        }

        $local = SocialConnection::query()->where('provider', 'tiktok')->first();

        try {
            if (! $local || $local->status !== 'active') {
                $account = $zernio->tiktokAccount();

                if ($account && ZernioApi::isHealthy($account)) {
                    $connection = $tiktok->sync($request->user()->id);

                    return redirect()->route('integrations.index')->with('status', 'TikTok conectado como '.$connection?->name.'. No se publicó nada.');
                }
            }

            return redirect()->away($zernio->startTikTokConnection(
                route('integrations.tiktok.callback'),
                $local?->external_id,
            ));
        } catch (ZernioApiException $exception) {
            return redirect()->route('integrations.index')->with('error', $exception->getMessage());
        }
    }

    public function tiktokCallback(Request $request, ZernioApi $zernio, ZernioTikTokConnection $tiktok): RedirectResponse
    {
        if ($request->filled('error')) {
            return redirect()->route('integrations.index')->with('error', 'TikTok no autorizó la conexión con Zernio. Puedes intentarlo de nuevo.');
        }

        if ($request->filled('profileId') && (string) $request->query('profileId') !== $zernio->profileId()) {
            return redirect()->route('integrations.index')->with('error', 'La cuenta de Zernio no coincide con el perfil configurado.');
        }

        if (! $zernio->isConfigured()) {
            return redirect()->route('integrations.index')->with('error', 'Faltan ZERNIO_API_KEY y ZERNIO_PROFILE_ID en el entorno privado.');
        }

        try {
            $connection = $tiktok->sync($request->user()->id);
        } catch (ZernioApiException $exception) {
            return redirect()->route('integrations.index')->with('error', $exception->getMessage());
        }

        if (! $connection) {
            return redirect()->route('integrations.index')->with('error', 'Zernio no devolvió una cuenta de TikTok conectada. Inténtalo de nuevo.');
        }

        if ($connection->status !== 'active') {
            return redirect()->route('integrations.index')->with('error', 'TikTok quedó registrado en Zernio, pero necesita reconexión antes de publicar.');
        }

        return redirect()->route('integrations.index')->with('status', 'TikTok conectado como '.$connection->name.'. No se publicó nada.');
    }

    public function tiktokDisconnect(): RedirectResponse
    {
        SocialConnection::query()->where('provider', 'tiktok')->delete();

        return redirect()->route('integrations.index')->with('status', 'TikTok desconectado del administrador. La cuenta sigue conectada en Zernio.');
    }

    public function threadsRedirect(
        Request $request, ThreadsApi $threads): RedirectResponse
    {
        if (! $threads->isConfigured()) {
            return redirect()->route('integrations.index')->with('error', 'Faltan THREADS_APP_ID y THREADS_APP_SECRET en el entorno privado.');
        }

        $request->session()->put('threads_oauth_state', $state = Str::random(40));

        return redirect()->away($threads->authorizationUrl($state));
    }

    public function threadsCallback(Request $request, ThreadsApi $threads): RedirectResponse
    {
        $expected = (string) $request->session()->pull('threads_oauth_state', '');

        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect()->route('integrations.index')->with('error', 'Threads no autorizó la conexión. Puedes intentarlo de nuevo.');
        }

        if ($expected === '' || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect()->route('integrations.index')->with('error', 'La solicitud de conexión no es válida o expiró. Inténtalo de nuevo.');
        }

        try {
            $token = $threads->connect((string) $request->query('code'));
            $profile = $threads->profile($token['access_token']);
        } catch (ThreadsApiException $exception) {
            return redirect()->route('integrations.index')->with('error', $exception->getMessage());
        }

        SocialConnection::query()->updateOrCreate(['provider' => 'threads'], [
            'external_id' => $profile['id'] !== '' ? $profile['id'] : $token['user_id'],
            'name' => '@'.$profile['username'],
            'access_token' => $token['access_token'],
            'scopes' => ThreadsApi::SCOPES,
            'expires_at' => $token['expires_in'] > 0 ? CarbonImmutable::now()->addSeconds($token['expires_in']) : null,
            'status' => 'active',
            'last_error' => null,
            'connected_by' => $request->user()->id,
        ]);

        return redirect()->route('integrations.index')->with('status', 'Threads conectado como @'.$profile['username'].'. No se publicó nada.');
    }

    public function threadsDisconnect(): RedirectResponse
    {
        SocialConnection::query()->where('provider', 'threads')->delete();

        return redirect()->route('integrations.index')->with('status', 'Threads desconectado y token eliminado.');
    }

    /**
     * Instagram se publica con el token de la página vinculada a la cuenta profesional.
     *
     * @param  array{id: string, name: string, access_token: string}  $page
     * @param  array{expires_at: ?int, scopes: list<string>}  $info
     */
    private function linkInstagram(FacebookGraph $graph, array $page, array $info, int $userId): string
    {
        try {
            $account = $graph->instagramAccount($page['id'], $page['access_token']);
        } catch (FacebookGraphException $exception) {
            SocialConnection::query()->where('provider', 'instagram')->delete();

            return 'Instagram no se pudo consultar: '.$exception->getMessage();
        }

        if (! $account) {
            SocialConnection::query()->where('provider', 'instagram')->delete();

            return 'Instagram no quedó conectado: la página no tiene una cuenta profesional vinculada.';
        }

        SocialConnection::query()->updateOrCreate(['provider' => 'instagram'], [
            'external_id' => $account['id'],
            'name' => '@'.$account['username'],
            'access_token' => $page['access_token'],
            'scopes' => $info['scopes'],
            'expires_at' => $info['expires_at'] ? CarbonImmutable::createFromTimestampUTC($info['expires_at']) : null,
            'status' => 'active',
            'last_error' => null,
            'connected_by' => $userId,
        ]);

        return 'Instagram conectado como @'.$account['username'].'.';
    }

    /** @return list<array{id: string, name: string, access_token: string}> */
    private function pendingPages(Request $request): array
    {
        $payload = $request->session()->get(self::PENDING_PAGES_KEY);

        if (! is_string($payload)) {
            return [];
        }

        try {
            return json_decode(Crypt::decryptString($payload), true) ?: [];
        } catch (\Throwable) {
            return [];
        }
    }
}
