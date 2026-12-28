@extends('install.layout')

@section('title', 'Database')

@section('content')
    <h1>Database</h1>

    @php
        $runtimeConnection = \App\Ark\Install\RuntimeDatabaseConfig::read()['connection'];
        $selectedConnection = old('db_connection', $defaults['db_connection'] ?? 'mysql');
        if (! is_string($selectedConnection)) {
            $selectedConnection = '';
        }
        $fieldAttributes = function (string $field, array $hints = []) use ($errors): string {
            $ids = $hints;
            $attributes = '';
            if ($errors->has($field)) {
                $ids[] = $field.'_error';
                $attributes .= ' aria-invalid="true"';
            }
            if ($ids !== []) {
                $attributes .= ' aria-describedby="'.e(implode(' ', $ids)).'"';
            }
            return $attributes;
        };
    @endphp

    @if ($managed)
        <p class="lead">ARK already created the database for this installation. Confirm the application URL, then continue.</p>
    @else
        <p class="lead">
            Connect an empty MySQL or PostgreSQL database. ARK will test the connection without changing any tables.
            @if ($envMode === 'immutable')
                This host uses an environment that cannot be written during setup. Connection values below come from the runtime configuration.
            @endif
        </p>
        @if (! isset(\App\Ark\Install\InstallerDatabase::SUPPORTED[$runtimeConnection]))
            <div class="error-box" role="alert">The server's DB_CONNECTION setting is unsupported or conflicts with DB_URL. Correct the server configuration or choose a supported database engine below.</div>
        @endif
    @endif

    @if ($errors->has('database'))
        <div class="error-box" id="database_error" role="alert">{{ $errors->first('database') }}</div>
    @endif

    @if (session('install_http_warning'))
        <div class="warn-box">You entered an HTTP URL. Production shops should use HTTPS.</div>
    @endif

    <form method="post" action="{{ route('install.database.test') }}" @if ($errors->has('database')) aria-describedby="database_error" @endif>
        @csrf

        <label for="app_url">Application URL</label>
        <input id="app_url" name="app_url" type="url" required autocomplete="url" value="{{ old('app_url', $suggestedUrl) }}" {!! $fieldAttributes('app_url', ['app_url_hint']) !!}>
        <p class="hint" id="app_url_hint">Suggested from this request. Correct if behind a reverse proxy.</p>
        @error('app_url') <p class="field-error" id="app_url_error">{{ $message }}</p> @enderror

        @if ($managed)
            <p><strong>Database engine:</strong> {{ \App\Ark\Install\InstallerDatabase::label($runtimeConnection) }}</p>
            <div class="db-status {{ $databaseStatus === 'connected' ? 'is-ok' : 'is-fail' }}" role="status">
                <strong>Database</strong>
                @if ($databaseStatus === 'connected')
                    <span>Connected</span>
                @else
                    <span>{{ $databaseMessage ?: 'Could not connect.' }}</span>
                @endif
            </div>
            <p class="hint">Credentials stay on this server. You do not need to enter them.</p>

            <div class="actions">
                <a class="btn btn-secondary" href="{{ route('install.system') }}">Back</a>
                <button class="btn btn-primary" type="submit" @disabled($databaseStatus !== 'connected')>Continue</button>
            </div>
            <p class="hint">
                <a href="{{ route('install.database', ['manual' => 1]) }}">Use a different database</a>
            </p>
        @else
            @if ($runtimeManaged)
                <input type="hidden" name="manual" value="1">
            @endif

            <label for="db_connection">Database engine</label>
            <select id="db_connection" name="db_connection" required {!! $fieldAttributes('db_connection', ['db_connection_hint']) !!}>
                @if (! isset(\App\Ark\Install\InstallerDatabase::SUPPORTED[$selectedConnection]))
                    <option value="" selected disabled>Choose a database engine</option>
                @endif
                @foreach (\App\Ark\Install\InstallerDatabase::SUPPORTED as $connectionValue => $connectionLabel)
                    <option value="{{ $connectionValue }}" @selected($selectedConnection === $connectionValue)>{{ $connectionLabel }}</option>
                @endforeach
            </select>
            <p class="hint" id="db_connection_hint">MySQL is the default. The port changes automatically when it is still set to the previous engine's default.</p>
            @error('db_connection') <p class="field-error" id="db_connection_error">{{ $message }}</p> @enderror

            <label for="db_host">Database host</label>
            <input id="db_host" name="db_host" required autocapitalize="none" spellcheck="false" value="{{ old('db_host', $defaults['db_host']) }}" {!! $fieldAttributes('db_host') !!}>
            @error('db_host') <p class="field-error" id="db_host_error">{{ $message }}</p> @enderror

            <div class="row">
                <div>
                    <label for="db_port">Port</label>
                    <input id="db_port" name="db_port" type="number" inputmode="numeric" min="1" max="65535" step="1" required value="{{ old('db_port', $defaults['db_port']) }}" {!! $fieldAttributes('db_port', ['db_port_hint']) !!}>
                    <p class="hint" id="db_port_hint">Default: 3306 for MySQL, 5432 for PostgreSQL.</p>
                    @error('db_port') <p class="field-error" id="db_port_error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="db_database">Database name</label>
                    <input id="db_database" name="db_database" required autocapitalize="none" spellcheck="false" value="{{ old('db_database', $defaults['db_database']) }}" {!! $fieldAttributes('db_database') !!}>
                    @error('db_database') <p class="field-error" id="db_database_error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="row">
                <div>
                    <label for="db_username">Username</label>
                    <input id="db_username" name="db_username" required value="{{ old('db_username', $defaults['db_username']) }}" autocomplete="off" {!! $fieldAttributes('db_username') !!}>
                    @error('db_username') <p class="field-error" id="db_username_error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="db_password">Password</label>
                    <input id="db_password" name="db_password" type="password" value="" autocomplete="new-password" {!! $fieldAttributes('db_password', $defaults['runtime_password_configured'] ? ['db_password_hint'] : []) !!}>
                    @if ($defaults['runtime_password_configured'])
                        <p class="hint" id="db_password_hint">Already configured on this host. Leave blank to keep using it.</p>
                    @endif
                    @error('db_password') <p class="field-error" id="db_password_error">{{ $message }}</p> @enderror
                </div>
            </div>

            <p class="sr-only" id="db_engine_status" role="status" aria-live="polite" aria-atomic="true"></p>

            <div class="actions">
                <a class="btn btn-secondary" href="{{ route('install.system') }}">Back</a>
                <button class="btn btn-primary" type="submit">Test Connection</button>
            </div>
            @if ($runtimeManaged)
                <p class="hint">
                    <a href="{{ route('install.database') }}">Use the database ARK created</a>
                </p>
            @endif
        @endif
    </form>

    @if (! $managed)
        <script>
            (function () {
                const engine = document.getElementById('db_connection');
                const port = document.getElementById('db_port');
                const status = document.getElementById('db_engine_status');
                if (!engine || !port) {
                    return;
                }

                const defaults = { mysql: '3306', pgsql: '5432' };
                let previous = engine.value;

                engine.addEventListener('change', function () {
                    const next = engine.value;
                    if (port.value === '' || port.value === defaults[previous]) {
                        if (defaults[next]) {
                            port.value = defaults[next];
                        }
                    }
                    previous = next;
                    if (status) {
                        const label = engine.options[engine.selectedIndex].text;
                        status.textContent = label + ' selected. Database port: ' + port.value + '.';
                    }
                });
            })();
        </script>
    @endif
@endsection
