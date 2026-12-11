# Neora Studio — Client Child Theme Architecture

`themes/neora-studio` implements the 10-section Neora Studio homepage cleanly atop `themes/neora-theme` without modifying `themes/neora-theme/` or `plugins/neora-core/`.

## Homepage Sections (`front-page.php` & `studio-front-page` composition)

1. `studio/hero` — Full-screen composition with sculpted 3D-inspired crystal orb SVG, editorial headline, studio intro, and dual CTAs.
2. `studio/portfolio` — Asymmetric two-column Selected Work grid covering website projects and brand identity work (`src/components/studio-portfolio.js`).
3. `studio/about` — Two-column editorial Studio Introduction.
4. `studio/services` — Three visual categories (Digital Experiences, Brand Identity, Ongoing Growth).
5. `studio/philosophy` — Purposeful Design, Technical Precision, Continuous Evolution.
6. `studio/why-neora` — Four differentiators in a balanced grid.
7. `studio/process` — Five-stage dashed architectural timeline (Discovery, Strategy, Design, Development, Launch & Growth).
8. `studio/testimonials` — Reusable testimonial component with zero fabricated reviews (`neora_studio_testimonials` filter).
9. `studio/insights` — Three editorial article cards sourced from live WordPress posts/pages.
10. `studio/contact-cta` — Closing callout paired with the parent accessible modal (`ui/modal`) + glass footer (`template-parts/site-footer.php`).
