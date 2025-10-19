<?php
/**
 * Admin settings page template
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap wp-zabbix-settings">
    <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
    
    <div class="wp-zabbix-container">
        <!-- API Key Section -->
        <div class="postbox">
            <div class="postbox-header">
                <h2>🔑 API Key Management</h2>
            </div>
            <div class="inside">
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label>Current API Key</label>
                        </th>
                        <td>
                            <input type="text" 
                                   id="wp-zabbix-api-key" 
                                   value="<?php echo esc_attr($api_key); ?>" 
                                   readonly 
                                   class="regular-text code" 
                                   style="width: 100%; max-width: 600px;">
                            <button type="button" 
                                    class="button button-secondary" 
                                    onclick="copyToClipboard()">
                                📋 Copy
                            </button>
                            <p class="description">
                                Use this API key in your Zabbix configuration. Keep it secure!
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <label>Generate New API Key</label>
                        </th>
                        <td>
                            <form method="post" onsubmit="return confirm('This will invalidate the old API key. Continue?');">
                                <?php wp_nonce_field('wp_zabbix_regenerate_key_action'); ?>
                                <input type="hidden" name="wp_zabbix_regenerate_key" value="1">
                                <button type="submit" class="button button-primary">
                                    🔄 Generate New Key
                                </button>
                            </form>
                            <p class="description">
                                This will invalidate the current API key and generate a new one.
                            </p>
                        </td>
                    </tr>
                </table>
            </div>
        </div>
        
        <!-- Endpoint Information -->
        <div class="postbox">
            <div class="postbox-header">
                <h2>🌐 API Endpoint Information</h2>
            </div>
            <div class="inside">
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label>Endpoint URL</label>
                        </th>
                        <td>
                            <input type="text" 
                                   id="wp-zabbix-endpoint" 
                                   value="<?php echo esc_url($endpoint_url); ?>" 
                                   readonly 
                                   class="regular-text code" 
                                   style="width: 100%; max-width: 600px;">
                            <button type="button" 
                                    class="button button-secondary" 
                                    onclick="copyEndpoint()">
                                📋 Copy
                            </button>
                            <p class="description">
                                Send GET requests to this URL from Zabbix.
                            </p>
                        </td>
                    </tr>
                </table>
                
                <h3>📖 Usage Examples</h3>
                
                <h4>cURL Command:</h4>
                <pre class="code-block"><code>curl -H "X-API-Key: <?php echo esc_attr($api_key); ?>" \
     <?php echo esc_url($endpoint_url); ?></code></pre>
                
                <h4>Alternative (Query Parameter):</h4>
                <pre class="code-block"><code>curl "<?php echo esc_url($endpoint_url); ?>?api_key=<?php echo esc_attr($api_key); ?>"</code></pre>
                
                <h4>Zabbix HTTP Agent Item Configuration:</h4>
                <div class="zabbix-config">
                    <ul>
                        <li><strong>Type:</strong> HTTP agent</li>
                        <li><strong>URL:</strong> <code><?php echo esc_url($endpoint_url); ?></code></li>
                        <li><strong>Request type:</strong> GET</li>
                        <li><strong>Request headers:</strong> <code>X-API-Key: <?php echo esc_attr($api_key); ?></code></li>
                        <li><strong>Update interval:</strong> 5m (recommended)</li>
                    </ul>
                </div>
                
                <h4>Test Endpoint:</h4>
                <button type="button" class="button button-secondary" onclick="testEndpoint()">
                    🧪 Test Endpoint
                </button>
                <div id="test-result" style="margin-top: 10px;"></div>
            </div>
        </div>
        
        <!-- Collected Metrics -->
        <div class="postbox">
            <div class="postbox-header">
                <h2>📊 Collected Metrics</h2>
            </div>
            <div class="inside">
                <p>This plugin collects the following metrics and returns them in JSON format:</p>
                <ul class="metrics-list">
                    <li>✅ <strong>WordPress Status:</strong> Version, update availability</li>
                    <li>✅ <strong>Plugin Status:</strong> Total plugins, active plugins, available updates</li>
                    <li>✅ <strong>Theme Status:</strong> Active theme, available updates</li>
                    <li>✅ <strong>PHP Information:</strong> PHP version, memory limit, max execution time</li>
                    <li>✅ <strong>Database Information:</strong> MySQL/MariaDB version, database size</li>
                    <li>✅ <strong>Disk Usage:</strong> Upload directory size, total disk usage</li>
                    <li>✅ <strong>Performance:</strong> Response time, uptime, load average</li>
                    <li>✅ <strong>Security:</strong> Failed login attempts, XML-RPC status, file edit permissions</li>
                    <li>✅ <strong>Cron Jobs:</strong> Total jobs, next run time, stuck jobs detection</li>
                    <li>✅ <strong>Error Tracking:</strong> Debug log size, recent errors, fatal/warning counts</li>
                    <li>✅ <strong>SSL Certificate:</strong> Certificate status, expiry date, days until expiration</li>
                    <li>✅ <strong>Site Information:</strong> Site URL, admin email, language</li>
                </ul>
            </div>
        </div>
        
        <!-- Security Notes -->
        <div class="postbox">
            <div class="postbox-header">
                <h2>🔒 Security Notes</h2>
            </div>
            <div class="inside">
                <div class="notice notice-warning inline">
                    <p><strong>⚠️ Important:</strong></p>
                    <ul>
                        <li>Never share your API key publicly</li>
                        <li>Regenerate the API key if you suspect it has been compromised</li>
                        <li>Limit endpoint access to trusted IP addresses only (firewall rules)</li>
                        <li>HTTPS is strongly recommended for secure transmission</li>
                        <li>The plugin provides read-only access - no data can be modified</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function copyToClipboard() {
    const apiKeyInput = document.getElementById('wp-zabbix-api-key');
    apiKeyInput.select();
    document.execCommand('copy');
    alert('API Key copied to clipboard!');
}

function copyEndpoint() {
    const endpointInput = document.getElementById('wp-zabbix-endpoint');
    endpointInput.select();
    document.execCommand('copy');
    alert('Endpoint URL copied to clipboard!');
}

function testEndpoint() {
    const resultDiv = document.getElementById('test-result');
    resultDiv.innerHTML = '<p>Testing endpoint...</p>';
    
    fetch('<?php echo esc_url($endpoint_url); ?>', {
        headers: {
            'X-API-Key': '<?php echo esc_js($api_key); ?>'
        }
    })
    .then(response => response.json())
    .then(data => {
        resultDiv.innerHTML = '<div class="notice notice-success inline"><p>✅ Success! Endpoint is working properly.</p><pre>' + 
            JSON.stringify(data, null, 2) + '</pre></div>';
    })
    .catch(error => {
        resultDiv.innerHTML = '<div class="notice notice-error inline"><p>❌ Error: ' + error.message + '</p></div>';
    });
}
</script>
