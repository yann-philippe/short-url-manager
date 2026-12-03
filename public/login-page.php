<?php
/**
 * Page de connexion pour Short URL Manager
 */

// Sécurité : Empêcher l'accès direct
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Afficher la page de connexion
 */
function surl_display_login_page() {
    $error = '';
    
    // Traitement du formulaire de connexion
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['surl_password'])) {
        if (surl_validate_password($_POST['surl_password'])) {
            surl_login();
            // Rediriger vers la page de création
            wp_redirect(home_url('/surl'));
            exit;
        } else {
            $error = 'Mot de passe incorrect.';
        }
    }
    
    // Affichage de la page
    ?>
    <!DOCTYPE html>
    <html <?php language_attributes(); ?>>
    <head>
        <meta charset="<?php bloginfo('charset'); ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Connexion - Short URL Manager</title>
        <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="<?php echo SURL_PLUGIN_URL; ?>assets/style.css?v=<?php echo SURL_VERSION; ?>">
        <style>
            /* Styles spécifiques à la page de connexion */
            .surl-login-container {
                max-width: 400px;
            }
            
            .surl-login-icon {
                font-size: 48px;
                margin-bottom: 20px;
            }
            
            .surl-password-hint {
                margin-top: 20px;
                padding: 15px;
                background: #f0f8ff;
                border-radius: 8px;
                border: 1px solid #cce5ff;
                color: #004085;
                font-size: 14px;
                text-align: center;
            }
            
            .surl-features {
                margin-top: 30px;
                padding: 20px;
                background: #f8f9fa;
                border-radius: 8px;
            }
            
            .surl-features h3 {
                font-size: 16px;
                margin-bottom: 15px;
                color: #333;
            }
            
            .surl-features ul {
                list-style: none;
                padding: 0;
                margin: 0;
            }
            
            .surl-features li {
                padding: 8px 0;
                color: #666;
                font-size: 14px;
                display: flex;
                align-items: center;
            }
            
            .surl-features li:before {
                content: "✓";
                color: #28a745;
                font-weight: bold;
                margin-right: 10px;
            }
            
            @keyframes shake {
                0%, 100% { transform: translateX(0); }
                10%, 30%, 50%, 70%, 90% { transform: translateX(-5px); }
                20%, 40%, 60%, 80% { transform: translateX(5px); }
            }
            
            .surl-error-shake {
                animation: shake 0.5s ease-in-out;
            }
        </style>
    </head>
    <body>
        <div class="surl-container surl-login-container">
            <div class="surl-header">
                <div class="surl-login-icon">🔐</div>
                <h1>Connexion requise</h1>
                <p>Entrez le mot de passe pour accéder au générateur d'URLs courtes</p>
            </div>
            
            <form class="surl-form" method="post" action="<?php echo esc_url(home_url('/surl')); ?>">
                <div class="surl-input-group">
                    <label class="surl-input-label" for="surl_password">Mot de passe</label>
                    <input 
                        type="password" 
                        name="surl_password" 
                        id="surl_password"
                        class="surl-input <?php echo $error ? 'surl-error-shake' : ''; ?>" 
                        placeholder="Entrez le mot de passe"
                        required
                        autofocus
                    >
                </div>
                
                <button type="submit" class="surl-button">
                    <span class="surl-button-text">Se connecter</span>
                    <span class="surl-button-icon">→</span>
                </button>
                
                <?php if ($error): ?>
                    <div class="surl-error">
                        <strong>⚠️ Erreur :</strong> <?php echo esc_html($error); ?>
                    </div>
                <?php endif; ?>
            </form>
            
            <div class="surl-features">
                <h3>🚀 Fonctionnalités disponibles :</h3>
                <ul>
                    <li>Création d'URLs courtes personnalisées</li>
                    <li>Génération automatique de QR codes</li>
                    <li>Gestion de la durée de vie des liens</li>
                    <li>Liens permanents disponibles</li>
                    <li>Statistiques de clics</li>
                    <li>Interface d'administration complète</li>
                </ul>
            </div>
            
            <div class="surl-footer">
                <p>
                    <a href="<?php echo home_url(); ?>">← Retour à l'accueil</a>
                </p>
            </div>
        </div>
        
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Focus sur le champ mot de passe
            const passwordField = document.getElementById('surl_password');
            if (passwordField) {
                passwordField.focus();
            }
            
            // Retirer la classe d'animation après l'animation
            const errorInput = document.querySelector('.surl-error-shake');
            if (errorInput) {
                setTimeout(function() {
                    errorInput.classList.remove('surl-error-shake');
                }, 500);
            }
            
            // Afficher/masquer le mot de passe (optionnel)
            const form = document.querySelector('.surl-form');
            const showPasswordBtn = document.createElement('button');
            showPasswordBtn.type = 'button';
            showPasswordBtn.className = 'surl-show-password';
            showPasswordBtn.innerHTML = '👁️';
            showPasswordBtn.style.cssText = 'position: absolute; right: 15px; top: 50%; transform: translateY(-50%); background: none; border: none; cursor: pointer; font-size: 20px; padding: 5px;';
            
            const inputGroup = document.querySelector('.surl-input-group');
            inputGroup.style.position = 'relative';
            
            passwordField.parentNode.appendChild(showPasswordBtn);
            
            showPasswordBtn.addEventListener('click', function() {
                if (passwordField.type === 'password') {
                    passwordField.type = 'text';
                    this.innerHTML = '🙈';
                } else {
                    passwordField.type = 'password';
                    this.innerHTML = '👁️';
                }
            });
        });
        </script>
    </body>
    </html>
    <?php
}