<?php
/**
 * Page de création d'URL courte pour Short URL Manager
 */

// Sécurité : Empêcher l'accès direct
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Afficher la page de création
 */
function surl_display_create_page() {
    // Vérifier l'authentification
    if (!surl_is_authenticated()) {
        wp_redirect(home_url('/surl'));
        exit;
    }
    
    $message = '';
    $error = '';
    $warning = '';
    $qr_code_url = '';
    $short_url = '';
    $generated_code = '';
    $existing_url = null;
    $show_existing = false;
    
    // Traitement de la déconnexion
    if (isset($_POST['surl_logout'])) {
        surl_logout();
        wp_redirect(home_url('/surl'));
        exit;
    }
    
    // Traitement de la création d'URL
    if (isset($_POST['surl_url']) && !empty($_POST['surl_url'])) {
        // Vérifier le nonce
        if (!isset($_POST['surl_nonce']) || !wp_verify_nonce($_POST['surl_nonce'], 'surl_create_url')) {
            $error = 'Erreur de sécurité. Veuillez réessayer.';
        } else {
            $url = esc_url_raw(trim($_POST['surl_url']));
            $custom_code = surl_sanitize_code(trim($_POST['surl_custom'] ?? ''));
            $expiration_date = sanitize_text_field(trim($_POST['surl_expiration'] ?? ''));
            $never_expires = isset($_POST['surl_never_expires']) ? true : false;
            $force_new = isset($_POST['surl_force_new']) ? true : false;
            
            // Validation de l'URL
            if (!surl_validate_url($url)) {
                $error = 'URL invalide. Veuillez entrer une URL valide commençant par http:// ou https://';
            } else {
                // Vérifier si l'URL existe déjà (sauf si on force la création)
                if (!$force_new && empty($custom_code)) {
                    $existing_url = surl_check_existing_active_url($url);
                    if ($existing_url) {
                        $show_existing = true;
                        $short_url = surl_get_short_url($existing_url->code);
                        $qr_code_url = surl_generate_qr_code($short_url);
                        $generated_code = $existing_url->code;
                        
                        $warning = 'Cette URL a déjà été raccourcie !';
                        
                        // Ajouter les infos sur le lien existant
                        $created_date = mysql2date('d/m/Y à H:i', $existing_url->created);
                        $clicks_text = $existing_url->clicks . ' clic' . ($existing_url->clicks > 1 ? 's' : '');
                        
                        if (empty($existing_url->expires)) {
                            $warning .= sprintf(
                                '<br><small>Créé le %s • %s • Lien permanent</small>',
                                $created_date,
                                $clicks_text
                            );
                        } else {
                            $expires_date = mysql2date('d/m/Y', $existing_url->expires);
                            $warning .= sprintf(
                                '<br><small>Créé le %s • %s • Expire le %s</small>',
                                $created_date,
                                $clicks_text,
                                $expires_date
                            );
                        }
                    }
                }
                
                // Si pas de lien existant ou si on force la création
                if (!$show_existing || $force_new) {
                    // Gestion de l'expiration
                    $expiration_datetime = null;
                    if (!$never_expires) {
                        if (empty($expiration_date)) {
                            $expiration_date = surl_get_default_expiration();
                        }
                        
                        $expiration_datetime = date('Y-m-d H:i:s', strtotime($expiration_date . ' 23:59:59'));
                        if (strtotime($expiration_date) <= time()) {
                            $error = 'La date d\'expiration doit être dans le futur.';
                        }
                    }
                    
                    // Validation du code personnalisé
                    if (!empty($custom_code) && !surl_validate_custom_code($custom_code)) {
                        if (surl_code_exists($custom_code)) {
                            $error = 'Ce code personnalisé est déjà utilisé. Veuillez en choisir un autre.';
                        } elseif (surl_check_url_conflicts($custom_code)) {
                            $error = 'Ce code est réservé par WordPress. Veuillez en choisir un autre.';
                        } else {
                            $error = 'Code personnalisé invalide. Utilisez uniquement des lettres et des chiffres (1-12 caractères).';
                        }
                    } elseif (empty($error)) {
                        $code = !empty($custom_code) ? $custom_code : surl_generate_unique_code(6);
                        
                        // Créer l'URL courte
                        $result = surl_create_short_url($code, $url, $expiration_datetime);
                        
                        if ($result !== false) {
                            $short_url = surl_get_short_url($code);
                            $qr_code_url = surl_generate_qr_code($short_url);
                            $generated_code = $code;
                            
                            if ($never_expires) {
                                $message = "URL créée avec succès : <a href=\"$short_url\" target=\"_blank\">$short_url</a><br><small>✨ Lien permanent (n'expire jamais)</small>";
                            } else {
                                $exp_date = surl_format_date($expiration_date);
                                $message = "URL créée avec succès : <a href=\"$short_url\" target=\"_blank\">$short_url</a><br><small>Expire le : $exp_date</small>";
                            }
                            
                            if ($force_new && $existing_url) {
                                $message .= '<br><small>ℹ️ Nouveau lien créé malgré l\'existence d\'un lien précédent.</small>';
                            }
                        } else {
                            $error = 'Erreur lors de la création de l\'URL. Veuillez réessayer.';
                        }
                    }
                }
            }
        }
    }
    
    // Obtenir les statistiques
    $stats = surl_get_statistics();
    
    ?>
    <!DOCTYPE html>
    <html <?php language_attributes(); ?>>
    <head>
        <meta charset="<?php bloginfo('charset'); ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Créer une URL courte - Short URL Manager</title>
        <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="<?php echo SURL_PLUGIN_URL; ?>assets/style.css?v=<?php echo SURL_VERSION; ?>">
        <style>
            /* Styles spécifiques à la page de création */
            .surl-stats-bar {
                display: flex;
                gap: 15px;
                margin-bottom: 30px;
                flex-wrap: wrap;
            }
            
            .surl-stat-item {
                flex: 1;
                min-width: 120px;
                background: #f8f9fa;
                padding: 15px;
                border-radius: 8px;
                text-align: center;
                border: 1px solid #e9ecef;
            }
            
            .surl-stat-value {
                font-size: 24px;
                font-weight: 700;
                color: #667eea;
                display: block;
            }
            
            .surl-stat-label {
                font-size: 12px;
                color: #6c757d;
                text-transform: uppercase;
                margin-top: 5px;
                display: block;
            }
            
            .surl-help-text {
                font-size: 12px;
                color: #6c757d;
                margin-top: 5px;
            }
            
            .surl-code-preview {
                margin-top: 10px;
                padding: 10px;
                background: #f0f8ff;
                border-radius: 6px;
                font-family: 'Courier New', monospace;
                color: #0066cc;
                display: none;
            }
            
            .surl-admin-link {
                position: absolute;
                top: 20px;
                right: 20px;
                background: #fff;
                padding: 8px 16px;
                border-radius: 6px;
                box-shadow: 0 2px 5px rgba(0,0,0,0.1);
                text-decoration: none;
                color: #667eea;
                font-size: 14px;
                transition: all 0.3s ease;
            }
            
            .surl-admin-link:hover {
                transform: translateY(-2px);
                box-shadow: 0 4px 10px rgba(0,0,0,0.15);
            }
            
            .surl-warning {
                padding: 16px;
                border-radius: 8px;
                margin: 20px 0;
                background: #fff3cd;
                color: #856404;
                border: 1px solid #ffeaa7;
                animation: fadeIn 0.3s ease-out;
            }
            
            .surl-warning strong {
                display: block;
                margin-bottom: 5px;
            }
            
            .surl-existing-actions {
                display: flex;
                gap: 10px;
                margin-top: 20px;
                justify-content: center;
                flex-wrap: wrap;
            }
            
            .surl-force-new-button {
                background: #6c757d;
                color: white;
                border: none;
                padding: 12px 24px;
                border-radius: 6px;
                cursor: pointer;
                font-size: 14px;
                font-weight: 500;
                transition: all 0.3s ease;
            }
            
            .surl-force-new-button:hover {
                background: #5a6268;
                transform: translateY(-2px);
            }
            
            .surl-use-existing-button {
                background: #28a745;
                color: white;
                border: none;
                padding: 12px 24px;
                border-radius: 6px;
                cursor: pointer;
                font-size: 14px;
                font-weight: 500;
                transition: all 0.3s ease;
            }
            
            .surl-use-existing-button:hover {
                background: #218838;
                transform: translateY(-2px);
            }
            
            @media (max-width: 600px) {
                .surl-admin-link {
                    position: static;
                    display: block;
                    margin-bottom: 20px;
                    text-align: center;
                }
                
                .surl-existing-actions {
                    flex-direction: column;
                }
                
                .surl-existing-actions button {
                    width: 100%;
                }
            }
        </style>
    </head>
    <body>
        <?php if (current_user_can('manage_options')): ?>
            <a href="<?php echo admin_url('admin.php?page=surl-admin'); ?>" class="surl-admin-link">
                ⚙️ Administration
            </a>
        <?php endif; ?>
        
        <div class="surl-container">
            <div class="surl-header">
                <h1>🔗 Créer une URL courte</h1>
                <p>Transformez vos liens longs en URLs courtes et mémorisables</p>
            </div>
            
            <!-- Statistiques -->
            <div class="surl-stats-bar">
                <div class="surl-stat-item">
                    <span class="surl-stat-value"><?php echo number_format($stats->total_urls); ?></span>
                    <span class="surl-stat-label">URLs créées</span>
                </div>
                <div class="surl-stat-item">
                    <span class="surl-stat-value"><?php echo number_format($stats->total_clicks ?: 0); ?></span>
                    <span class="surl-stat-label">Clics totaux</span>
                </div>
                <div class="surl-stat-item">
                    <span class="surl-stat-value"><?php echo number_format($stats->permanent_urls); ?></span>
                    <span class="surl-stat-label">Permanents</span>
                </div>
            </div>
            
            <?php if (!$show_existing): ?>
            <form class="surl-form" method="post" action="<?php echo esc_url(home_url('/surl')); ?>">
                <?php wp_nonce_field('surl_create_url', 'surl_nonce'); ?>
                
                <div class="surl-input-group">
                    <label class="surl-input-label">URL à raccourcir *</label>
                    <input 
                        type="url" 
                        name="surl_url" 
                        class="surl-input" 
                        placeholder="https://example.com/very/long/url" 
                        required
                        value="<?php echo isset($_POST['surl_url']) ? esc_attr($_POST['surl_url']) : ''; ?>"
                    >
                    <div class="surl-help-text">
                        Entrez l'URL complète que vous souhaitez raccourcir
                    </div>
                </div>
                
                <div class="surl-input-group">
                    <label class="surl-input-label">Code personnalisé (optionnel)</label>
                    <input 
                        type="text" 
                        name="surl_custom" 
                        id="surl_custom"
                        class="surl-input" 
                        maxlength="12" 
                        placeholder="MonCode123"
                        pattern="[A-Za-z0-9]{1,12}"
                        value="<?php echo isset($_POST['surl_custom']) ? esc_attr($_POST['surl_custom']) : ''; ?>"
                    >
                    <div class="surl-help-text">
                        Laissez vide pour générer automatiquement. Lettres et chiffres uniquement.
                    </div>
                    <div id="surl_code_preview" class="surl-code-preview"></div>
                </div>
                
                <div class="surl-input-group">
                    <label class="surl-input-label">Date d'expiration</label>
                    <input 
                        type="date" 
                        name="surl_expiration" 
                        id="surl_expiration" 
                        class="surl-input" 
                        min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" 
                        value="<?php echo surl_get_default_expiration(); ?>"
                    >
                    <div class="surl-help-text">
                        Par défaut : 6 mois à partir d'aujourd'hui
                    </div>
                </div>
                
                <label class="surl-checkbox-group">
                    <input 
                        type="checkbox" 
                        name="surl_never_expires" 
                        id="surl_never_expires" 
                        class="surl-checkbox"
                        <?php echo isset($_POST['surl_never_expires']) ? 'checked' : ''; ?>
                    >
                    <span class="surl-checkbox-label">✨ Lien permanent (n'expire jamais)</span>
                </label>
                
                <button type="submit" class="surl-button">
                    <span class="surl-button-text">✨ Générer l'URL courte</span>
                </button>
            </form>
            <?php endif; ?>
            
            <?php if ($show_existing && $existing_url): ?>
                <div class="surl-warning">
                    <strong>⚠️ Cette URL existe déjà !</strong>
                    <?php echo wp_kses_post($warning); ?>
                </div>
                
                <div class="surl-qr-container">
                    <img src="<?php echo esc_url($qr_code_url); ?>" alt="QR Code pour <?php echo esc_attr($short_url); ?>">
                    <p>📱 Scannez ce QR code pour accéder rapidement à votre lien</p>
                    
                    <div class="surl-shortcode" id="shortcode" title="Cliquez pour copier">
                        <?php echo esc_html($generated_code); ?>
                    </div>
                    <p><strong>Code court existant</strong></p>
                    
                    <div class="surl-copy-section">
                        <input type="text" value="<?php echo esc_attr($short_url); ?>" class="surl-copy-input" id="short-url-input" readonly>
                        <button type="button" class="surl-copy-button" onclick="copyShortUrl()">
                            📋 Copier l'URL
                        </button>
                    </div>
                    
                    <div class="surl-existing-actions">
                        <button type="button" class="surl-use-existing-button" onclick="window.location.href='<?php echo home_url('/surl'); ?>'">
                            ✅ Utiliser ce lien existant
                        </button>
                        <form method="post" style="display: inline;">
                            <?php wp_nonce_field('surl_create_url', 'surl_nonce'); ?>
                            <input type="hidden" name="surl_url" value="<?php echo esc_attr($url); ?>">
                            <input type="hidden" name="surl_force_new" value="1">
                            <button type="submit" class="surl-force-new-button">
                                🔄 Créer un nouveau lien quand même
                            </button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($qr_code_url && $short_url && $generated_code && !$show_existing): ?>
                <div class="surl-qr-container">
                    <img src="<?php echo esc_url($qr_code_url); ?>" alt="QR Code pour <?php echo esc_attr($short_url); ?>">
                    <p>📱 Scannez ce QR code pour accéder rapidement à votre lien</p>
                    
                    <div class="surl-shortcode" id="shortcode" title="Cliquez pour copier">
                        <?php echo esc_html($generated_code); ?>
                    </div>
                    <p><strong>Code court à retenir</strong></p>
                    
                    <div class="surl-copy-section">
                        <input type="text" value="<?php echo esc_attr($short_url); ?>" class="surl-copy-input" id="short-url-input" readonly>
                        <button type="button" class="surl-copy-button" onclick="copyShortUrl()">
                            📋 Copier l'URL
                        </button>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php if ($message && !$show_existing): ?>
                <div class="surl-message surl-success">
                    <?php echo wp_kses_post($message); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="surl-error">
                    <strong>⚠️ Erreur :</strong> <?php echo esc_html($error); ?>
                </div>
            <?php endif; ?>
            
            <div class="surl-logout">
                <form method="post" style="display: inline;">
                    <button type="submit" name="surl_logout" class="surl-button secondary">
                        🚪 Se déconnecter
                    </button>
                </form>
            </div>
        </div>
        
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Aperçu du code personnalisé
            const customInput = document.getElementById('surl_custom');
            const preview = document.getElementById('surl_code_preview');
            const homeUrl = '<?php echo home_url(); ?>';
            
            if (customInput && preview) {
                customInput.addEventListener('input', function() {
                    if (this.value.trim()) {
                        preview.textContent = homeUrl + '/' + this.value;
                        preview.style.display = 'block';
                    } else {
                        preview.style.display = 'none';
                    }
                });
            }
            
            // Gérer la case à cocher "N'expire jamais"
            const neverExpiresCheckbox = document.getElementById('surl_never_expires');
            const expirationInput = document.getElementById('surl_expiration');
            
            if (neverExpiresCheckbox && expirationInput) {
                neverExpiresCheckbox.addEventListener('change', function() {
                    if (this.checked) {
                        expirationInput.disabled = true;
                        expirationInput.value = '';
                    } else {
                        expirationInput.disabled = false;
                        expirationInput.value = '<?php echo surl_get_default_expiration(); ?>';
                    }
                });
                
                // État initial
                if (neverExpiresCheckbox.checked) {
                    expirationInput.disabled = true;
                }
            }
            
            // Copier le shortcode au clic
            const shortcode = document.getElementById('shortcode');
            if (shortcode) {
                shortcode.addEventListener('click', function() {
                    selectText(this);
                    document.execCommand('copy');
                    
                    // Feedback visuel
                    this.style.background = '#d4edda';
                    setTimeout(() => {
                        this.style.background = '#fff';
                    }, 300);
                });
            }
        });
        
        // Fonction pour sélectionner du texte
        function selectText(element) {
            if (window.getSelection) {
                const selection = window.getSelection();
                const range = document.createRange();
                range.selectNodeContents(element);
                selection.removeAllRanges();
                selection.addRange(range);
            }
        }
        
        // Fonction pour copier l'URL courte
        function copyShortUrl() {
            const input = document.getElementById('short-url-input');
            const button = event.target;
            
            input.select();
            document.execCommand('copy');
            
            // Feedback
            const originalText = button.textContent;
            button.textContent = '✅ Copié !';
            button.style.background = '#28a745';
            
            setTimeout(() => {
                button.textContent = originalText;
                button.style.background = '';
            }, 2000);
        }
        </script>
    </body>
    </html>
    <?php
}