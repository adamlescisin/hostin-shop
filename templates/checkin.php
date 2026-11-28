<?php
/**
 * Stand-alone check-in screen.
 *
 * @var object[]            $events
 * @var object|null         $event
 * @var array<string,mixed> $config
 */
defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#111827">
<title>Odbavení vstupenek</title>
<link rel="stylesheet" href="<?php echo esc_url( HS_URL . 'assets/css/checkin.css?ver=' . HS_VERSION ); ?>">
</head>
<body>
<header class="ci-top">
	<form method="get" class="ci-event">
		<?php if ( ! get_option( 'permalink_structure' ) ) : ?>
			<input type="hidden" name="hs_checkin" value="1">
		<?php endif; ?>
		<select name="akce" onchange="this.form.submit()" aria-label="Akce">
			<?php foreach ( $events as $hs_e ) : ?>
				<option value="<?php echo esc_attr( (string) $hs_e->id ); ?>" <?php selected( $event && (int) $event->id === (int) $hs_e->id ); ?>><?php echo esc_html( $hs_e->title ); ?></option>
			<?php endforeach; ?>
		</select>
	</form>
	<div class="ci-counter" id="ci-counter" title="Odbaveno / zaplacených vstupenek">– / –</div>
	<div class="ci-net" id="ci-net"><span class="ci-dot"></span><span id="ci-net-text">…</span></div>
</header>

<?php if ( ! $event ) : ?>
	<main class="ci-main"><p class="ci-empty">Žádná akce není nastavena.</p></main>
<?php else : ?>
<nav class="ci-tabs" role="tablist">
	<button type="button" class="ci-tab is-active" data-tab="scan" role="tab">Skenovat</button>
	<button type="button" class="ci-tab" data-tab="search" role="tab">Hledat hosta</button>
</nav>

<main class="ci-main">
	<section class="ci-panel is-active" data-panel="scan">
		<div class="ci-camera" id="ci-camera">
			<video id="ci-video" playsinline muted></video>
			<div class="ci-frame" aria-hidden="true"></div>
			<button type="button" class="ci-start" id="ci-start">Spustit kameru</button>
		</div>
		<form class="ci-manual" id="ci-manual" autocomplete="off">
			<input type="text" id="ci-code" placeholder="Zadat kód ručně" autocapitalize="characters" spellcheck="false">
			<button type="submit">Ověřit</button>
		</form>
	</section>

	<section class="ci-panel" data-panel="search">
		<input type="search" id="ci-search" class="ci-search" placeholder="Jméno, číslo vstupenky, objednávky nebo stůl…" autocomplete="off">
		<ul class="ci-list" id="ci-list"></ul>
	</section>
</main>

<footer class="ci-foot">
	<span id="ci-sync">Načítám seznam hostů…</span>
	<button type="button" id="ci-reload">Aktualizovat</button>
</footer>

<div class="ci-result" id="ci-result" hidden>
	<div class="ci-result__inner">
		<div class="ci-result__status" id="ci-r-status"></div>
		<div class="ci-result__msg" id="ci-r-msg"></div>
		<div class="ci-result__table" id="ci-r-table-wrap">
			<span>STŮL</span>
			<strong id="ci-r-table"></strong>
		</div>
		<div class="ci-result__name" id="ci-r-name"></div>
		<div class="ci-result__meta" id="ci-r-meta"></div>
		<div class="ci-result__actions">
			<button type="button" class="ci-btn ci-btn--primary" id="ci-r-close">Další host</button>
			<button type="button" class="ci-btn" id="ci-r-force" hidden>Přesto vpustit</button>
			<button type="button" class="ci-btn ci-btn--link" id="ci-r-undo" hidden>Zrušit odbavení</button>
		</div>
	</div>
</div>
<?php endif; ?>

<script>window.HS_CHECKIN = <?php echo wp_json_encode( $config ); ?>;</script>
<script src="<?php echo esc_url( HS_URL . 'assets/js/checkin.js?ver=' . HS_VERSION ); ?>"></script>
</body>
</html>
