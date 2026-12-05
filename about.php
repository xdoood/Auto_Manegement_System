<?php
// about.php — public About page.
require 'includes/config.php';

$pageTitle = 'About';
require 'includes/header.php';
?>

<h1 class="h3 mb-1">About Our Workshop</h1>
<p class="text-soft mb-4">Small workshop, organised process.</p>

<div class="card mb-3">
    <div class="card-body">
        <h6 class="card-title mb-2">Who we are</h6>
        <p class="text-soft small mb-0">
            We are a small car repair workshop that has been operating since 2010.
            Our team includes engineers and technical employees who handle everything
            from routine maintenance to complete engine repairs.
        </p>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="card card-hover h-100">
            <div class="card-body">
                <h6 class="card-title mb-2">Our Experience</h6>
                <p class="text-soft small mb-0">
                    More than 15 years of experience with all major car brands,
                    including German, Japanese and Korean vehicles.
                </p>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card card-hover h-100">
            <div class="card-body">
                <h6 class="card-title mb-2">Our Services</h6>
                <p class="text-soft small mb-0">
                    Engine repair, brakes, suspension, electrical work, air conditioning
                    and periodic maintenance services.
                </p>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card card-hover h-100">
            <div class="card-body">
                <h6 class="card-title mb-2">Our Goals</h6>
                <ul class="text-soft small mb-0">
                    <li>Complete every repair with the correct spare parts.</li>
                    <li>Keep a full service history for every customer vehicle.</li>
                    <li>Make the workflow clear between customers and our team.</li>
                </ul>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card card-hover h-100">
            <div class="card-body">
                <h6 class="card-title mb-2">Why Choose Us</h6>
                <ul class="text-soft small mb-0">
                    <li>Qualified engineers and technical employees.</li>
                    <li>Original spare parts with documented inventory.</li>
                    <li>Clear job order tracking from inspection to completion.</li>
                    <li>Transparent prices and honest technical reports.</li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
