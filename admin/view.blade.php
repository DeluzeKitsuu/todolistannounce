<div class="row">
    <div class="col-md-8">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">Discord Bot &amp; OAuth2 Configuration</h3>
            </div>
            <form id="discord-settings-form">
                <div class="box-body">
                    <div id="settings-alert" class="alert" style="display: none;"></div>

                    <div class="form-group">
                        <label for="redirect_uri">OAuth2 Redirect URI (Register this in Discord Developer Portal)</label>
                        <input type="text" id="redirect_uri" class="form-control" readonly>
                        <p class="help-block">
                            Copy this exact URL into <strong>Discord Developer Portal &rarr; OAuth2 &rarr; Redirects</strong>.
                        </p>
                    </div>

                    <div class="form-group">
                        <label for="client_id">Discord Application Client ID</label>
                        <input type="text" id="client_id" class="form-control" placeholder="e.g. 123456789012345678">
                    </div>

                    <div class="form-group">
                        <label for="client_secret">Discord Application Client Secret</label>
                        <input type="password" id="client_secret" class="form-control" placeholder="Leave blank to keep existing secret">
                        <p class="help-block" id="secret_hint"></p>
                    </div>

                    <div class="form-group">
                        <label for="bot_token">Discord Bot Token</label>
                        <input type="password" id="bot_token" class="form-control" placeholder="Leave blank to keep existing token">
                        <p class="help-block" id="token_hint"></p>
                    </div>

                    <div class="form-group">
                        <label for="invite_url">Mutual Discord Server Invite URL (Optional)</label>
                        <input type="url" id="invite_url" class="form-control" placeholder="https://discord.gg/yourserver">
                        <p class="help-block">
                            Users must share at least one Discord server with your bot to receive Direct Messages.
                        </p>
                    </div>
                </div>
                <div class="box-footer">
                    <button type="submit" class="btn btn-primary">Save Discord Settings</button>
                    <button type="button" id="run-reminders-btn" class="btn btn-default pull-right">
                        Run Reminder &amp; Cleanup Check Now
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-md-4">
        <div class="box box-info">
            <div class="box-header with-border">
                <h3 class="box-title">Setup Instructions</h3>
            </div>
            <div class="box-body">
                <ol style="padding-left: 18px;">
                    <li>Create an application in the <strong>Discord Developer Portal</strong>.</li>
                    <li>Under <strong>Bot</strong>, generate and copy the <strong>Bot Token</strong>, then invite the bot to your community Discord server.</li>
                    <li>Under <strong>OAuth2</strong>, copy the <strong>Client ID</strong> and <strong>Client Secret</strong>, and add the Redirect URI shown on the left.</li>
                    <li>Automatic <strong>3-day, 2-day, and 1-day</strong> expiration reminders and cleanup run automatically every 5 minutes via Pterodactyl's built-in scheduler—no manual crontab setup is required.</li>
                </ol>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = document.querySelector('meta[name="_token"]')?.getAttribute('content') || '';
    const alertBox = document.getElementById('settings-alert');

    function showAlert(type, text) {
        alertBox.className = 'alert alert-' + type;
        alertBox.textContent = text;
        alertBox.style.display = 'block';
    }

    fetch('/api/client/extensions/todolistannounce/admin/discord', {
        headers: { 'Accept': 'application/json' }
    })
    .then(r => r.json())
    .then(res => {
        const d = res.data || {};
        document.getElementById('redirect_uri').value = d.redirect_uri || '';
        document.getElementById('client_id').value = d.client_id || '';
        document.getElementById('invite_url').value = d.invite_url || '';
        document.getElementById('secret_hint').textContent = d.has_client_secret ? 'Current secret saved (' + d.client_secret_hint + ')' : 'Not configured yet.';
        document.getElementById('token_hint').textContent = d.has_bot_token ? 'Current token saved (' + d.bot_token_hint + ')' : 'Not configured yet.';
    });

    document.getElementById('discord-settings-form').addEventListener('submit', function (e) {
        e.preventDefault();
        fetch('/api/client/extensions/todolistannounce/admin/discord', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: JSON.stringify({
                client_id: document.getElementById('client_id').value,
                client_secret: document.getElementById('client_secret').value,
                bot_token: document.getElementById('bot_token').value,
                invite_url: document.getElementById('invite_url').value
            })
        })
        .then(async r => {
            const data = await r.json();
            if (!r.ok) throw new Error(data.message || 'Failed to save settings.');
            document.getElementById('client_secret').value = '';
            document.getElementById('bot_token').value = '';
            showAlert('success', 'Discord Bot & OAuth2 settings saved successfully.');
        })
        .catch(err => showAlert('danger', err.message));
    });

    document.getElementById('run-reminders-btn').addEventListener('click', function () {
        fetch('/api/client/extensions/todolistannounce/admin/discord/run-reminders', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            }
        })
        .then(r => r.json())
        .then(res => {
            const s = res.data || { reminded: 0, deleted: 0 };
            showAlert('info', `Check complete: ${s.reminded} reminder(s) sent, ${s.deleted} expired to-do(s) deleted.`);
        });
    });
});
</script>