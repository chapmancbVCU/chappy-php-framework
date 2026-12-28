<?php
declare(strict_types=1);
namespace Console\Helpers\Stubs\Auth;

use Console\Helpers\Stubs\UserModelStub;

/**
 * Collection of controller stubs.
 */
class Controllers {
    /**
     * The React.js supported version.
     *
     * @return string The contents of the controller class.
     */
    public static function jsController(): string {
        $userModel = UserModelStub::fqcn();
        $userClass = UserModelStub::shortName();

        return <<<PHP
<?php
declare(strict_types=1);
namespace App\Controllers;
use Core\Controller;
use {$userModel};
use Core\Lib\Auth\LoginResult;
use Core\Models\Login;
use Core\Services\ACLService;
use Core\Models\ProfileImages;
use Core\Services\AuthService;
use Core\Services\LoginService;
use Core\Session;

/**
 * Implements support for our Auth controller.  Functions found in this 
 * class will support tasks related to the user registration and 
 * authentication.
 */
class AuthController extends Controller {
    
    /**
     * Manages login action processes.
     *
     * @return void
     */
    public function loginAction(): void {
        \$loginModel = new Login();
        if(\$this->request->isPost()) {
            \$this->request->csrfCheck();
            \$loginModel->assign(\$this->request->get());
            \$loginModel->validator();
            if(\$loginModel->validationPassed()){
                \$result = LoginService::attempt(\$this->request, \$loginModel, \$_POST['username']);
                self::loginRedirects(\$result);
            }
        }

        \$this->view->props = [
            'login' => \$loginModel,
            'errors' => \$loginModel->getErrorMessages(),
            'rememberMeChecked' => \$loginModel->getRememberMeChecked()
        ];
        \$this->view->renderJsx('auth.Login');
    }

    /**
     * Handles messaging and redirects for loginAction based on status of LoginResult.
     *
     * @param LoginResult \$result The resulting status of a login attempt.
     * @return void
     */
    private function loginRedirects(LoginResult \$result): void {
        switch(\$result->status) {
                case LoginResult::SUCCESS:
                    redirect(env('DEFAULT_CONTROLLER'));
                    break;
                case LoginResult::NEEDS_RESET:
                    redirect('auth.resetPassword', [\$result->user->id]);
                    break;
                case LoginResult::INACTIVE:
                    flashMessage(Session::DANGER, 'Account is currently inactive');
                    redirect('auth.login');
                    break;
                case LoginResult::LOCKED:
                    flashMessage(Session::DANGER, 'Your account has been locked due to too many failed login attempts.');
                    redirect('auth.login');
                    break;
                case LoginResult::INVALID:
                    // Error message already added to \$loginModel by the service.
                    break;
            }
    }

    /**
     * Logs user out and redirect to login screen.
     *
     * @return void
     */
    public function logoutAction(): void {
        AuthService::logout(\$this->request);
        redirect('auth.login');
    }

    /**
     * Manages actions related to user registration.
     *
     * @return void
     */
    public function registerAction(): void {
        \$user = new {$userClass}();
        if(\$this->request->isPost()) {
            \$this->request->csrfCheck();
            
            // Handle file upload
            \$uploads = AuthService::profileImageUpload(\$user);

            // React escapes text when it is displayed, so save it as it was typed.
            \$user->assign(\$this->request->raw(), {$userClass}::whiteList, {$userClass}::WHITELIST);
            // The login feature uses get(), so these must use it too.
            \$user->assign(\$this->request->get(), ['username', 'password'], {$userClass}::WHITELIST);
            \$user->confirm = AuthService::confirm(\$this->request);
            \$user->acl = ACLService::setAclAtRegistration();
            \$user->save();
            if(\$user->validationPassed()) {
                if(\$uploads) {
                    ProfileImages::uploadProfileImage((int)\$user->id, \$uploads);
                }
                redirect('auth.login');
            }
        }

        \$this->view->props = [
            'user' => \$user,
            'errors' => \$user->getErrorMessages()
        ];
        \$this->view->renderJsx('auth.Register');
    }

    /**
     * Lets a user whose account is flagged for a password reset set a new 
     * password.  Only works for the user recorded by 
     * AuthService::beginPasswordReset() during login in this session.
     *
     * @param int \$id The id of the user whose password we want to reset.
     * @return void
     */
    public function resetPasswordAction(int \$id): void {
        // Only the user whose login just triggered the forced reset may use 
        // this page.  Anyone else, including someone following the reset 
        // email, is sent to log in first.
        \$user = AuthService::pendingPasswordResetUser((int)\$id);
        if(!\$user) {
            flashMessage(Session::INFO, 'Log in to finish resetting your password.');
            redirect('auth.login');
            return;
        }
        \$user->password = "";
        if(\$this->request->isPost()) {
            \$this->request->csrfCheck();
            AuthService::passwordReset(\$this->request, \$user);
        }

        \$user->setChangePassword(false);
        \$this->view->props = [
            'user' => \$user,
            'errors' => \$user->getErrorMessages(),
        ];
        \$this->view->renderJsx('auth.ResetPassword');
    }
}
PHP;
    }

    /**
     * The PHP supported version.
     *
     * @return string The contents of the controller class.
     */
    public static function phpController(): string {
        $userModel = UserModelStub::fqcn();
        $userClass = UserModelStub::shortName();

        return <<<PHP
<?php
declare(strict_types=1);
namespace App\Controllers;
use Core\Controller;
use {$userModel};
use Core\Lib\Auth\LoginResult;
use Core\Models\Login;
use Core\Services\ACLService;
use Core\Models\ProfileImages;
use Core\Services\AuthService;
use Core\Services\LoginService;
use Core\Session;

/**
 * Implements support for our Auth controller.  Functions found in this 
 * class will support tasks related to the user registration and 
 * authentication.
 */
class AuthController extends Controller {
    
    /**
     * Manages login action processes.
     *
     * @return void
     */
    public function loginAction(): void {
        \$loginModel = new Login();
        if(\$this->request->isPost()) {
            \$this->request->csrfCheck();
            \$loginModel->assign(\$this->request->get());
            \$loginModel->validator();
            if(\$loginModel->validationPassed()){
                \$result = LoginService::attempt(\$this->request, \$loginModel, \$_POST['username']);
                self::loginRedirects(\$result);
            }
        }

        \$this->view->login = \$loginModel;
        \$this->view->displayErrors = \$loginModel->getErrorMessages();
        \$this->view->render('auth.login');
    }

    /**
     * Handles messaging and redirects for loginAction based on status of LoginResult.
     *
     * @param LoginResult \$result The resulting status of a login attempt.
     * @return void
     */
    private function loginRedirects(LoginResult \$result): void {
        switch(\$result->status) {
                case LoginResult::SUCCESS:
                    redirect(env('DEFAULT_CONTROLLER'));
                    break;
                case LoginResult::NEEDS_RESET:
                    redirect('auth.resetPassword', [\$result->user->id]);
                    break;
                case LoginResult::INACTIVE:
                    flashMessage(Session::DANGER, 'Account is currently inactive');
                    redirect('auth.login');
                    break;
                case LoginResult::LOCKED:
                    flashMessage(Session::DANGER, 'Your account has been locked due to too many failed login attempts.');
                    redirect('auth.login');
                    break;
                case LoginResult::INVALID:
                    // Error message already added to \$loginModel by the service.
                    break;
            }
    }

    /**
     * Logs user out and redirect to login screen.
     *
     * @return void
     */
    public function logoutAction(): void {
        AuthService::logout(\$this->request);
        redirect('auth.login');
    }

    /**
     * Manages actions related to user registration.
     *
     * @return void
     */
    public function registerAction(): void {
        \$user = new {$userClass}();
        if(\$this->request->isPost()) {
            \$this->request->csrfCheck();
            
            // Handle file upload
            \$uploads = AuthService::profileImageUpload(\$user);

            \$user->assign(\$this->request->get(), {$userClass}::whiteList, {$userClass}::WHITELIST);
            \$user->confirm = AuthService::confirm(\$this->request);
            \$user->acl = ACLService::setAclAtRegistration();
            \$user->save();
            if(\$user->validationPassed()) {
                if(\$uploads) {
                    ProfileImages::uploadProfileImage((int)\$user->id, \$uploads);
                }
                redirect('auth.login');
            }
        }

        \$this->view->user = \$user;
        \$this->view->displayErrors = \$user->getErrorMessages();
        \$this->view->render('auth.register');
    }

    /**
     * Lets a user whose account is flagged for a password reset set a new 
     * password.  Only works for the user recorded by 
     * AuthService::beginPasswordReset() during login in this session.
     *
     * @param int \$id The id of the user whose password we want to reset.
     * @return void
     */
    public function resetPasswordAction(int \$id): void {
        // Only the user whose login just triggered the forced reset may use 
        // this page.  Anyone else, including someone following the reset 
        // email, is sent to log in first.
        \$user = AuthService::pendingPasswordResetUser((int)\$id);
        if(!\$user) {
            flashMessage(Session::INFO, 'Log in to finish resetting your password.');
            redirect('auth.login');
            return;
        }
        \$user->password = "";
        if(\$this->request->isPost()) {
            \$this->request->csrfCheck();
            AuthService::passwordReset(\$this->request, \$user);
        }

        \$user->setChangePassword(false);
        \$this->view->displayErrors = \$user->getErrorMessages();
        \$this->view->user = \$user;
        \$this->view->postAction = route('auth.resetPassword', [\$user->id]);
        \$this->view->render('auth.reset_password');
    }
}
PHP;
    }
}