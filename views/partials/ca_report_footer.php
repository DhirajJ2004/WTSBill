<?php
/**
 * Shared CA-Grade Report Footer Partial (Statutory Disclaimer & Authorization Section).
 *
 * Optional variables:
 * @var string $caDisclaimer
 * @var bool   $caShowAuthorization
 */
?>
<?php if (!empty($caDisclaimer)): ?>
    <div class="ca-disclaimer">
        <strong>Note:</strong> <?= e($caDisclaimer) ?>
    </div>
<?php endif; ?>

<?php if ($caShowAuthorization ?? true): ?>
    <div class="ca-auth-footer">
        <div class="ca-auth-box">Prepared By</div>
        <div class="ca-auth-box">Checked By</div>
        <div class="ca-auth-box">Authorized Signature</div>
        <div class="ca-auth-box">Company Stamp</div>
    </div>
<?php endif; ?>
