@php
    use App\Domain\Identity\ApiAbility;

    /*
     * The consent screen of the OAuth sign-in of an AI client: a standalone document with the panel's assets, no
     * external font, no client logo and no script. The client name and the redirect URI come from an anonymous
     * registration, so they are only ever printed escaped. league/oauth2-server has already matched the redirect_uri
     * of the query against the registered list when this view renders.
     */
    $redirectUri = $request->query('redirect_uri');

    if (! is_string($redirectUri) || $redirectUri === '') {
        $redirectUri = (string) ($client->redirect_uris[0] ?? '');
    }

    $redirectHost = parse_url($redirectUri, PHP_URL_HOST) ?: (parse_url($redirectUri, PHP_URL_SCHEME) ?: $redirectUri);
    $brand = trim(strip_tags(filament()->getBrandName()));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="fi">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="robots" content="noindex, nofollow" />
        <meta name="referrer" content="no-referrer" />

        <title>{{ __('mcp.oauth.title') }}@if (filled($brand)) - {{ $brand }}@endif</title>

        @filamentStyles

        {{ filament()->getTheme()->getHtml() }}

        <style>
            .oauth-heading {
                margin: 0;
                font-size: 1.5rem;
                line-height: 1.33;
                font-weight: 600;
                color: var(--gray-950);
                overflow-wrap: anywhere;
            }

            .oauth-text {
                margin: 1rem 0 0;
                font-size: 0.875rem;
                line-height: 1.43;
                color: var(--gray-600);
                overflow-wrap: anywhere;
            }

            .oauth-text strong {
                color: var(--gray-950);
                font-weight: 600;
            }

            .oauth-abilities {
                margin: 0.5rem 0 0;
                padding-left: 1.5rem;
                list-style: disc;
                font-size: 0.875rem;
                line-height: 1.43;
                color: var(--gray-600);
            }

            .oauth-abilities strong {
                color: var(--gray-950);
                font-weight: 600;
            }

            .oauth-actions {
                display: flex;
                flex-wrap: wrap;
                gap: 1rem;
                margin-top: 1.5rem;
            }

            @media (prefers-color-scheme: dark) {
                body.fi-body { background-color: var(--gray-950); }
                .fi-simple-main { background-color: var(--gray-900); }
                .oauth-heading, .oauth-text strong, .oauth-abilities strong { color: #fff; }
                .oauth-text, .oauth-abilities { color: var(--gray-400); }
            }
        </style>
    </head>

    <body class="fi-body fi-panel-{{ filament()->getId() }}">
        <div class="fi-simple-layout">
            <div class="fi-simple-main-ctn">
                <main id="fi-main-content" class="fi-simple-main fi-width-lg">
                    <div class="fi-simple-page">
                        <div class="fi-simple-page-content">
                            <div>
                                <h1 class="oauth-heading">{{ __('mcp.oauth.heading', ['client' => $client->name]) }}</h1>

                                <p class="oauth-text">
                                    {{ __('mcp.oauth.redirect') }} <strong>{{ $redirectHost }}</strong><br />
                                    {{ $redirectUri }}
                                </p>

                                <p class="oauth-text">{{ __('mcp.oauth.signed_in', ['email' => $user->email]) }}</p>

                                <p class="oauth-text">{{ __('mcp.oauth.grants') }}</p>

                                <ul class="oauth-abilities">
                                    @foreach (ApiAbility::mcp() as $ability)
                                        <li>
                                            <strong>{{ $ability->getLabel() }}</strong>:
                                            {{ __('kokpit.api_tokens.ability_descriptions.'.str_replace(':', '_', $ability->value)) }}
                                        </li>
                                    @endforeach
                                </ul>

                                <p class="oauth-text"><strong>{{ __('mcp.oauth.warning') }}</strong></p>

                                <div class="oauth-actions">
                                    <form method="post" action="{{ route('passport.authorizations.approve') }}">
                                        @csrf
                                        <input type="hidden" name="client_id" value="{{ $client->getKey() }}" />
                                        <input type="hidden" name="state" value="" />
                                        <input type="hidden" name="auth_token" value="{{ $authToken }}" />

                                        <x-filament::button type="submit">{{ __('mcp.oauth.approve') }}</x-filament::button>
                                    </form>

                                    <form method="post" action="{{ route('passport.authorizations.deny') }}">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="client_id" value="{{ $client->getKey() }}" />
                                        <input type="hidden" name="state" value="" />
                                        <input type="hidden" name="auth_token" value="{{ $authToken }}" />

                                        <x-filament::button type="submit" color="gray">{{ __('mcp.oauth.deny') }}</x-filament::button>
                                    </form>
                                </div>
                            </div>

                            @if (filled($brand))
                                <p class="oauth-text" style="text-align: center; margin-top: 2rem;">{{ $brand }}</p>
                            @endif
                        </div>
                    </div>
                </main>
            </div>
        </div>
    </body>
</html>
