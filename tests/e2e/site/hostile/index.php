<?php
/**
 * Test theme template
 *
 * @package PressPrimer_Flashcards
 * @subpackage Tests
 * @since 1.0.0
 */

?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta name="viewport" content="width=device-width">
	<link rel="stylesheet" href="<?php echo esc_url( get_stylesheet_uri() ); ?>"><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet ?>
	<?php wp_head(); ?>
</head>
<body>
	<main>
		<?php
		while ( have_posts() ) {
			the_post();
			the_content();
		}
		?>
	</main>
	<?php wp_footer(); ?>
</body>
</html>
