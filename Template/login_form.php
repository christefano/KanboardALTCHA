<?php if (defined('ALTCHA_PUBLIC_KEY') && ALTCHA_PUBLIC_KEY): ?>
<div id="altcha-container">
    <script src="https://cdn.altcha.org/altcha/latest/altcha.min.js"
            async defer></script>

    <altcha-widget
        challengeurl="https://altcha.com/api/v1/challenge"
        data-key="<?php echo htmlspecialchars(ALTCHA_PUBLIC_KEY, ENT_QUOTES, 'UTF-8'); ?>"
        name="altcha"
        auto="onload">
    </altcha-widget>
</div>
<?php else: ?>
<p class="alert alert-warning">
    <?php echo t('ALTCHA antispam is not configured. Contact your administrator.'); ?>
</p>
<?php endif; ?>
