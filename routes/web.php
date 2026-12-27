<?php

use App\Http\Controllers\AdminCompanyController;
use App\Http\Controllers\AdminCvReviewController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminOfferController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AccountDeletionController;
use App\Http\Controllers\CandidateOfferController;
use App\Http\Controllers\CandidateNotificationController;
use App\Http\Controllers\CandidateApplicationController;
use App\Http\Controllers\CandidateDocumentController;
use App\Http\Controllers\CandidateLanguageAssessmentController;
use App\Http\Controllers\CandidateProfileController;
use App\Http\Controllers\CandidatePrivacyController;
use App\Http\Controllers\RecruiterApplicationController;
use App\Http\Controllers\RecruiterBillingController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\RecruiterOfferController;
use App\Http\Controllers\RecruiterTeamController;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::post('/langue/{locale}', function (Request $request, string $locale) {
    abort_unless(in_array($locale, ['fr', 'en', 'de', 'es'], true), 404);

    $request->session()->put('locale', $locale);
    if ($request->user()) {
        $request->user()->forceFill(['preferred_locale' => $locale])->save();
    }

    return redirect()->route('home');
})->middleware('throttle:30,1')->name('locale.switch');

Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

Route::middleware('guest')->group(function () {
    Route::get('/inscription/candidat', [AuthController::class, 'showCandidateRegistration'])->name('register.candidate');
    Route::post('/inscription/candidat', [AuthController::class, 'registerCandidate'])->middleware('throttle:5,1')->name('register.candidate.store');
    Route::get('/inscription/recruteur', [AuthController::class, 'showRecruiterRegistration'])->name('register.recruiter');
    Route::post('/inscription/recruteur', [AuthController::class, 'registerRecruiter'])->middleware('throttle:5,1')->name('register.recruiter.store');
    Route::get('/connexion', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/connexion', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.store');
});

Route::middleware(['auth', 'account.active'])->group(function () {
    Route::get('/verification-email', fn () => auth()->user()->hasVerifiedEmail()
        ? redirect()->route(match (auth()->user()->account_type) {
            'admin' => 'admin.dashboard',
            'recruiter' => 'recruiter.dashboard',
            default => 'candidate.dashboard',
        })
        : view('auth.verify-email'))->name('verification.notice');

    Route::get('/verification-email/{id}/{hash}', function (EmailVerificationRequest $request) {
        $request->fulfill();
        return redirect()->route(match ($request->user()->account_type) {
            'admin' => 'admin.dashboard',
            'recruiter' => 'recruiter.dashboard',
            default => 'candidate.dashboard',
        })->with('status', 'Adresse e-mail vérifiée.');
    })->middleware(['signed', 'throttle:6,1'])->name('verification.verify');

    Route::post('/verification-email/notification', function (Request $request) {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended('/');
        }
        $request->user()->sendEmailVerificationNotification();
        return back()->with('status', 'verification-link-sent');
    })->middleware('throttle:6,1')->name('verification.send');

    Route::post('/deconnexion', [AuthController::class, 'logout'])->name('logout');

    Route::get('/compte/suppression', [AccountDeletionController::class, 'show'])->name('account.deletion.show');
    Route::post('/compte/entreprises/{company}/transfert', [AccountDeletionController::class, 'requestOwnershipTransfer'])->whereNumber('company')->middleware('throttle:5,1')->name('account.company.transfer');
    Route::get('/compte/transferts-entreprise/{transferRequest}/{token}/confirmer', [AccountDeletionController::class, 'showOwnershipTransferConfirmation'])->whereNumber('transferRequest')->where('token', '[A-Za-z0-9]+')->middleware(['verified', 'signed', 'throttle:6,1'])->name('account.company.transfer.confirm.show');
    Route::post('/compte/transferts-entreprise/{transferRequest}/{token}/confirmer', [AccountDeletionController::class, 'confirmOwnershipTransfer'])->whereNumber('transferRequest')->where('token', '[A-Za-z0-9]+')->middleware(['verified', 'signed', 'throttle:6,1'])->name('account.company.transfer.confirm');
    Route::post('/compte/entreprises/{company}/fermer', [AccountDeletionController::class, 'closeCompany'])->whereNumber('company')->middleware('throttle:5,1')->name('account.company.close');
    Route::delete('/compte', [AccountDeletionController::class, 'destroy'])->middleware('throttle:3,1')->name('account.destroy');

    Route::get('/candidat/tableau-de-bord', [AuthController::class, 'candidateDashboard'])->middleware('verified')
        ->name('candidate.dashboard');
    Route::get('/candidat/notifications', [CandidateNotificationController::class, 'index'])->middleware('verified')->name('candidate.notifications.index');
    Route::post('/candidat/notifications/{notification}/lue', [CandidateNotificationController::class, 'markRead'])->whereNumber('notification')->middleware(['verified', 'throttle:30,1'])->name('candidate.notifications.read');
    Route::get('/candidat/profil', [CandidateProfileController::class, 'edit'])->name('candidate.profile.edit');
    Route::put('/candidat/profil', [CandidateProfileController::class, 'update'])->name('candidate.profile.update');
    Route::post('/candidat/confidentialite/autoriser-partage-cv', [CandidatePrivacyController::class, 'grantOriginalCvSharing'])->middleware(['verified', 'throttle:5,1'])->name('candidate.privacy.grant-cv-sharing');
    Route::post('/candidat/confidentialite/retirer-partage-cv', [CandidatePrivacyController::class, 'withdrawOriginalCvSharing'])->middleware('throttle:5,1')->name('candidate.privacy.withdraw-cv-sharing');
    Route::get('/candidat/evaluation-linguistique', [CandidateLanguageAssessmentController::class, 'show'])->middleware('verified')->name('candidate.assessments.language');
    Route::post('/candidat/evaluation-linguistique/audios', [CandidateLanguageAssessmentController::class, 'uploadAudio'])->middleware(['verified', 'throttle:5,1'])->name('candidate.assessments.audio');
    Route::post('/candidat/evaluation-linguistique/quiz', [CandidateLanguageAssessmentController::class, 'startQuiz'])->middleware(['verified', 'throttle:3,1'])->name('candidate.assessments.quiz.start');
    Route::post('/candidat/evaluation-linguistique/quiz/reponses', [CandidateLanguageAssessmentController::class, 'submitQuiz'])->middleware(['verified', 'throttle:3,1'])->name('candidate.assessments.quiz.submit');
    Route::get('/candidat/cv', [CandidateDocumentController::class, 'index'])->middleware('verified')->name('candidate.documents.index');
    Route::post('/candidat/cv', [CandidateDocumentController::class, 'store'])->middleware(['verified', 'throttle:5,1'])->name('candidate.documents.store');
    Route::get('/candidat/cv/{document}', [CandidateDocumentController::class, 'download'])->whereNumber('document')->middleware('verified')->name('candidate.documents.download');
    Route::delete('/candidat/cv/{document}', [CandidateDocumentController::class, 'destroy'])->whereNumber('document')->middleware('verified')->name('candidate.documents.destroy');

    Route::get('/candidat/offres', [CandidateOfferController::class, 'index'])->middleware('verified')->name('candidate.offers.index');
    Route::get('/candidat/offres/{offer}', [CandidateOfferController::class, 'show'])->whereNumber('offer')->middleware('verified')->name('candidate.offers.show');
    Route::post('/candidat/offres/{offer}/postuler', [CandidateApplicationController::class, 'store'])->whereNumber('offer')->middleware(['verified', 'throttle:10,1'])->name('candidate.applications.store');
    Route::get('/candidat/candidatures', [CandidateApplicationController::class, 'index'])->middleware('verified')->name('candidate.applications.index');
    Route::post('/candidat/candidatures/{application}/retirer', [CandidateApplicationController::class, 'withdraw'])->whereNumber('application')->middleware(['verified', 'throttle:10,1'])->name('candidate.applications.withdraw');

    Route::get('/recruteur/invitation/{token}', [RecruiterTeamController::class, 'showInvitation'])->middleware('verified')->name('recruiter.team.invitation');
    Route::post('/recruteur/invitation/{token}', [RecruiterTeamController::class, 'accept'])->middleware(['verified', 'throttle:5,1'])->name('recruiter.team.accept');
    Route::get('/recruteur/equipe', [RecruiterTeamController::class, 'index'])->middleware('company.verified')->name('recruiter.team.index');
    Route::post('/recruteur/equipe/invitations', [RecruiterTeamController::class, 'invite'])->middleware(['company.verified', 'throttle:5,1'])->name('recruiter.team.invite');
    Route::post('/recruteur/equipe/invitations/{invitation}/renvoyer', [RecruiterTeamController::class, 'resendInvitation'])->whereNumber('invitation')->middleware(['company.verified', 'throttle:5,1'])->name('recruiter.team.invitation.resend');
    Route::delete('/recruteur/equipe/invitations/{invitation}', [RecruiterTeamController::class, 'revokeInvitation'])->whereNumber('invitation')->middleware('company.verified')->name('recruiter.team.invitation.revoke');
    Route::patch('/recruteur/equipe/membres/{member}/role', [RecruiterTeamController::class, 'updateRole'])->whereNumber('member')->middleware('company.verified')->name('recruiter.team.role');
    Route::delete('/recruteur/equipe/membres/{member}', [RecruiterTeamController::class, 'remove'])->whereNumber('member')->middleware('company.verified')->name('recruiter.team.remove');

    Route::get('/recruteur/facturation', [RecruiterBillingController::class, 'index'])->middleware('verified')->name('recruiter.billing.index');
    Route::post('/recruteur/facturation/checkout', [RecruiterBillingController::class, 'checkout'])->middleware(['verified', 'throttle:5,1'])->name('recruiter.billing.checkout');
    Route::post('/recruteur/facturation/portail', [RecruiterBillingController::class, 'portal'])->middleware(['verified', 'throttle:5,1'])->name('recruiter.billing.portal');

    Route::get('/recruteur/tableau-de-bord', [AuthController::class, 'recruiterDashboard'])->middleware('verified')
        ->name('recruiter.dashboard');
    Route::get('/recruteur/candidatures/{application}/evaluation-audio/{slot}', [RecruiterApplicationController::class, 'assessmentAudio'])->whereNumber('application')->middleware('company.verified')->name('recruiter.assessments.audio');
    Route::post('/recruteur/candidatures/{application}/evaluation-linguistique', [RecruiterApplicationController::class, 'saveLanguageReview'])->whereNumber('application')->middleware(['company.verified', 'throttle:10,1'])->name('recruiter.assessments.review');
    Route::get('/recruteur/candidatures/{application}/scorecard', [RecruiterApplicationController::class, 'scorecard'])->whereNumber('application')->middleware('company.verified')->name('recruiter.applications.scorecard');
    Route::get('/recruteur/candidatures', [RecruiterApplicationController::class, 'index'])->middleware('company.verified')->name('recruiter.applications.index');
    Route::post('/recruteur/candidatures/{application}/interet', [RecruiterApplicationController::class, 'registerInterest'])->whereNumber('application')->middleware(['company.verified', 'throttle:10,1'])->name('recruiter.applications.interest');
    Route::get('/recruteur/candidatures/{application}/cv-original', [RecruiterApplicationController::class, 'downloadOriginalCv'])->whereNumber('application')->middleware(['company.verified', 'throttle:5,1'])->name('recruiter.applications.cv-original');
    Route::get('/recruteur/candidatures/{application}/cv-anonymise', [RecruiterApplicationController::class, 'downloadApprovedCv'])->whereNumber('application')->middleware(['company.verified', 'throttle:10,1'])->name('recruiter.applications.cv');
    Route::patch('/recruteur/candidatures/{application}/statut', [RecruiterApplicationController::class, 'updateStatus'])->whereNumber('application')->middleware('company.verified')->name('recruiter.applications.status');

    Route::prefix('recruteur/offres')->name('recruiter.offers.')->middleware(['company.verified'])->group(function () {
        Route::get('/', [RecruiterOfferController::class, 'index'])->name('index');
        Route::get('/creer', [RecruiterOfferController::class, 'create'])->name('create');
        Route::post('/', [RecruiterOfferController::class, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{offer}/previsualiser', [RecruiterOfferController::class, 'preview'])->whereNumber('offer')->name('preview');
        Route::get('/{offer}/modifier', [RecruiterOfferController::class, 'edit'])->whereNumber('offer')->name('edit');
        Route::put('/{offer}', [RecruiterOfferController::class, 'update'])->whereNumber('offer')->name('update');
        Route::post('/{offer}/soumettre', [RecruiterOfferController::class, 'submitForReview'])->whereNumber('offer')->middleware('throttle:10,1')->name('submit');
        Route::post('/{offer}/annuler-validation', [RecruiterOfferController::class, 'cancelReview'])->whereNumber('offer')->middleware('throttle:10,1')->name('cancel-review');
    });

    Route::prefix('admin')->name('admin.')->middleware(['verified', 'tm.admin'])->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/utilisateurs', [AdminUserController::class, 'index'])->name('users.index');
        Route::patch('/utilisateurs/{user}/statut', [AdminUserController::class, 'updateStatus'])->name('users.status');
        Route::get('/entreprises', [AdminCompanyController::class, 'index'])->name('companies.index');
        Route::patch('/entreprises/{company}/statut', [AdminCompanyController::class, 'updateStatus'])->name('companies.status');
        Route::get('/offres', [AdminOfferController::class, 'index'])->name('offers.index');
        Route::get('/offres/{offer}', [AdminOfferController::class, 'show'])->whereNumber('offer')->name('offers.show');
        Route::patch('/offres/{offer}/statut', [AdminOfferController::class, 'updateStatus'])->name('offers.status');
        Route::get('/cv-a-controler', [AdminCvReviewController::class, 'index'])->name('cv-reviews.index');
        Route::get('/cv-a-controler/{document}', [AdminCvReviewController::class, 'show'])->whereNumber('document')->name('cv-reviews.show');
        Route::post('/cv-a-controler/{document}/generer-brouillon', [AdminCvReviewController::class, 'prepareDraft'])->whereNumber('document')->middleware('throttle:5,1')->name('cv-reviews.prepare');
        Route::get('/cv-a-controler/{document}/brouillon', [AdminCvReviewController::class, 'downloadDraft'])->whereNumber('document')->name('cv-reviews.draft');
        Route::post('/cv-a-controler/{document}/publier', [AdminCvReviewController::class, 'publish'])->whereNumber('document')->middleware('throttle:10,1')->name('cv-reviews.publish');
        Route::post('/cv-a-controler/{document}/decision', [AdminCvReviewController::class, 'decide'])->whereNumber('document')->middleware('throttle:10,1')->name('cv-reviews.decide');
        Route::get('/journal-audit', fn () => view('admin.audit', ['logs' => DB::table('audit_logs')->latest('created_at')->paginate(50)]))->name('audit.index');
    });
});
