<?php
/**
 * Template Name: Neora Studio — Home
 * Template Post Type: page
 *
 * The Neora Studio homepage, composed entirely from child-theme components.
 *
 * @package NeoraChildStarter
 */
declare(strict_types=1);
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
?>
<main id="primary" class="ns-home" tabindex="-1">
  <?php
  echo neora_theme_render_component( 'child/home-hero', [] );
  ?>
  <section class="ns-section ns-work" id="work">
    <div class="ns-container">
      <?php echo neora_theme_render_component( 'child/section-heading', [ 'eyebrow' => 'A FEW THINGS WE DO', 'title' => 'Selected work.', 'copy' => 'A collection of digital experiences and visual identities, made with clarity, character and care.' ] ); ?>
      <div class="ns-project-grid">
        <?php echo neora_theme_render_component( 'child/project-card', [ 'number' => '01', 'title' => 'A world of its own', 'category' => 'Digital experience · Concept direction', 'visual' => 'aurora' ] ); ?>
        <?php echo neora_theme_render_component( 'child/project-card', [ 'number' => '02', 'title' => 'Objects with meaning', 'category' => 'Brand identity · Art direction', 'visual' => 'atelier' ] ); ?>
        <?php echo neora_theme_render_component( 'child/project-card', [ 'number' => '03', 'title' => 'A better kind of commerce', 'category' => 'E-commerce · Digital design', 'visual' => 'commerce' ] ); ?>
      </div>
      <p class="ns-work-note">A glimpse into the kind of work we love to create. <span>More stories coming soon.</span></p>
    </div>
  </section>

  <section class="ns-intro ns-section">
    <div class="ns-container ns-intro__grid">
      <div class="ns-intro__aside"><span class="ns-vertical-label">THE STUDIO / 001</span><div class="ns-intro__symbol">N<span>.</span></div></div>
      <div class="ns-intro__content">
        <p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span>SMALL STUDIO. BIG PICTURE.</p>
        <h2 class="ns-heading">Good design gets attention.<br><em>Great experiences stay with you.</em></h2>
        <p class="ns-intro__copy">Neora is an independent creative studio bringing brand thinking, digital design and development together. We create thoughtful identities and websites that feel unmistakably yours — beautiful on the surface, considered all the way through.</p>
        <a class="ns-text-link" href="<?php echo esc_url( home_url( '/about/' ) ); ?>">A little more about us <span aria-hidden="true">↗</span></a>
      </div>
    </div>
  </section>

  <section class="ns-section ns-services" id="services">
    <div class="ns-container">
      <?php echo neora_theme_render_component( 'child/section-heading', [ 'eyebrow' => 'WHAT WE BRING TO THE TABLE', 'title' => 'From first thought<br>to <em>the finer details.</em>', 'copy' => 'One connected team for the way your brand looks, feels and works.' ] ); ?>
      <div class="ns-services-grid">
        <?php echo neora_theme_render_component( 'child/service-card', [ 'number' => '01', 'title' => 'Digital experiences', 'copy' => 'Distinctive websites built around your people, your purpose and your next chapter.', 'items' => [ 'Custom website design & development', 'E-commerce experiences', 'Educational platforms & LMS', 'UI/UX design & redesign' ] ] ); ?>
        <?php echo neora_theme_render_component( 'child/service-card', [ 'number' => '02', 'title' => 'Brand identity', 'copy' => 'A visual language with a point of view — consistent, memorable and made to last.', 'items' => [ 'Logo & visual identity', 'Art direction & brand systems', 'Packaging, labels & stationery', 'Print & editorial design' ] ] ); ?>
        <?php echo neora_theme_render_component( 'child/service-card', [ 'number' => '03', 'title' => 'Ongoing growth', 'copy' => 'A good launch is a beginning. We stay close and help your digital presence evolve.', 'items' => [ 'Website care & maintenance', 'Performance optimization', 'Continuous improvements', 'Technical support' ] ] ); ?>
      </div>
    </div>
  </section>

  <section class="ns-philosophy ns-section">
    <div class="ns-container">
      <div class="ns-philosophy__head">
        <p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span>THE NEORA POINT OF VIEW</p>
        <h2 class="ns-heading">A little more thought.<br><em>A lot more meaning.</em></h2>
      </div>
      <div class="ns-feature-list">
        <?php echo neora_theme_render_component( 'child/feature-item', [ 'number' => '01', 'title' => 'Purposeful by nature', 'copy' => 'Every choice has a reason. We bring clarity to the complex and make every detail earn its place.' ] ); ?>
        <?php echo neora_theme_render_component( 'child/feature-item', [ 'number' => '02', 'title' => 'Precise by design', 'copy' => 'A beautiful idea deserves thoughtful execution. Design and technology move together, never in competition.' ] ); ?>
        <?php echo neora_theme_render_component( 'child/feature-item', [ 'number' => '03', 'title' => 'Ready to evolve', 'copy' => 'We build with the future in mind — flexible foundations, lasting systems and room for what comes next.' ] ); ?>
      </div>
    </div>
  </section>

  <section class="ns-process ns-section">
    <div class="ns-container">
      <?php echo neora_theme_render_component( 'child/section-heading', [ 'eyebrow' => 'HOW WE GET THERE', 'title' => 'A clear path.<br><em>Exceptional outcomes.</em>', 'copy' => 'A collaborative process that keeps the big picture in focus and the details under control.' ] ); ?>
      <div class="ns-process-grid">
        <?php echo neora_theme_render_component( 'child/process-step', [ 'number' => '01', 'title' => 'Discover', 'copy' => 'We listen, ask better questions and get to the heart of what you need.' ] ); ?>
        <?php echo neora_theme_render_component( 'child/process-step', [ 'number' => '02', 'title' => 'Define', 'copy' => 'We shape the strategy, direction and structure before the pixels.' ] ); ?>
        <?php echo neora_theme_render_component( 'child/process-step', [ 'number' => '03', 'title' => 'Design', 'copy' => 'We turn the direction into a distinctive, intuitive experience.' ] ); ?>
        <?php echo neora_theme_render_component( 'child/process-step', [ 'number' => '04', 'title' => 'Develop', 'copy' => 'We bring it to life with care, precision and performance in mind.' ] ); ?>
        <?php echo neora_theme_render_component( 'child/process-step', [ 'number' => '05', 'title' => 'Evolve', 'copy' => 'We launch, learn and keep making the experience better.' ] ); ?>
      </div>
    </div>
  </section>

  <?php echo neora_theme_render_component( 'child/final-cta', [] ); ?>
</main>
<?php get_footer(); ?>
