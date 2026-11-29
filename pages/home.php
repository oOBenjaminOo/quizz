<?php if (($mode ?? '') !== 'home') { http_response_code(403); exit; } ?>
<section class="quiz-home" aria-labelledby="welcome-title">
    <div class="quiz-welcome">
        <h1 id="welcome-title">Bienvenue sur Quizz</h1>
        <p>Animez un questionnaire en direct ou répondez depuis votre téléphone.</p>
        <div class="welcome-actions">
            <a class="primary" href="?mode=play">Rejoindre une séance</a>
        </div>
    </div>
    <div class="welcome-device" aria-hidden="true">
        <div class="welcome-device-screen"></div>
        <div class="welcome-device-keys"><span>A</span><span>B</span><span>C</span><span>D</span><span>E</span><span>F</span></div>
    </div>
</section>
