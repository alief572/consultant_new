<?php if (!defined('BASEPATH')) exit('No direct script access allowed');

class Users extends Front_Controller
{

    public function __construct()
    {
        parent::__construct();
        $this->load->model(array('identitas_model'));
        $this->load->library('users/auth');

        $this->id_user  = $this->auth->user_id();
    }

    public function index()
    {
        redirect('users/setting');
    }

    public function login()
    {
        if ($this->auth->is_login()) {
            history("Login");
            redirect('/');
        }

        //$identitas = $this->identitas_model->find(1); => ERROR variable nama_program not define krn ga ada fieldnya di tabel identitas
        $identitas = $this->identitas_model->find_by(array('ididentitas' => 1)); // By Muhaemin => Di Form Login

        if (isset($_POST['login']) || $this->input->post('username')) {
            $username = $this->input->post('username');
            $password = $this->input->post('password');

            $this->auth->login($username, $password);
        }

        $this->template->set('idt', $identitas);
        $this->template->set_theme('default');
        $this->template->set_layout('login');
        $this->template->title('Login');
        $this->template->render('login_animate');
    }

    public function logout()
    {
        if (!empty($this->id_user)) {
            history("Logout");
        }
        $this->auth->logout();
    }

    public function is_2fa_enabled()
    {
        $user = $this->users_model->find($this->auth->user_id());
        return !empty($user->ga_secret);
    }

    /** User yang sedang login; selain itu diarahkan ke halaman login. */
    private function _user_login()
    {
        if (!$this->auth->is_login()) {
            redirect('login');
        }

        return $this->db->get_where('users', ['id_user' => $this->auth->user_id()])->row();
    }

    /** Private: hanya lewat confirm_setup_2fa() yang memeriksa password. */
    private function setup_2fa()
    {
        $user = $this->_user_login();
        if ($user->ga_secret) {
            $this->template->set_message('2FA sudah diaktifkan. Silakan reset 2FA terlebih dahulu jika ingin mengatur ulang.', 'danger');
            redirect('dashboard');
        }

        $ga = new PHPGangsta_GoogleAuthenticator();

        $secret = $ga->createSecret();

        // Simpan secret ke DB user
        if (!$this->users_model->simpan_2fa($user->id_user, $secret, '2FA diaktifkan', 'Diaktifkan')) {
            $this->template->set_message('2FA gagal disimpan, silakan coba lagi.', 'danger');
            redirect('dashboard');
        }
        $qrCodeUrl = $ga->getQRCodeGoogleUrl($user->nm_lengkap . '@CONSULTANT-ERP', $secret);

        $data['secret'] = $secret;
        $data['qrCodeUrl'] = $qrCodeUrl;

        $identitas = $this->identitas_model->find_by(array('ididentitas' => 1)); // By Muhaemin => Di Form Login
        $this->template->set('idt', $identitas);
        // $this->template->set_theme('bracket');
        // $this->template->set_layout('login');
        $this->template->title('Login');
        $this->template->render('setup_2fa', $data);
    }

    public function verify_2fa()
    {
        $identitas = $this->identitas_model->find_by(array('ididentitas' => 1)); // By Muhaemin => Di Form Login
        $user = $this->_user_login();
        $secret = $user->ga_secret;

        if (!$secret) {
            $this->session->set_flashdata('error', '2FA belum diaktifkan. Silakan aktifkan terlebih dahulu.');
            redirect('users/confirm_setup_2fa');
        }

        $this->template->set('idt', $identitas);
        // $this->template->set_theme('bracket');
        // $this->template->set_layout('login');
        $this->template->title('Login');
        $this->template->render('verify_2fa');
    }

    public function confirm_reset_2fa()
    {
        $user = $this->_user_login();
        if (!$user->ga_secret) {
            $this->template->set_message('2FA belum diaktifkan.', 'danger');
            redirect('dashboard');
        }

        if ($this->input->post()) {
            $ga = new PHPGangsta_GoogleAuthenticator();
            // Satu pesan untuk keduanya, supaya tidak ketahuan mana yang salah.
            if (!password_verify((string) $this->input->post('password'), $user->password) || !$ga->verifyCode($user->ga_secret, (string) $this->input->post('otp'), 2)) {
                $this->session->set_flashdata('error', 'Password atau kode OTP salah.');
                redirect('users/confirm_reset_2fa');
            }

            return $this->reset_2fa();
        }

        $this->template->render('confirm_reset_2fa', ['user' => $user]);
    }

    /** Private: hanya lewat confirm_reset_2fa() yang memeriksa password dan OTP. */
    private function reset_2fa()
    {
        if (!$this->users_model->simpan_2fa($this->auth->user_id(), null, '2FA direset', 'Direset')) {
            $this->template->set_message('2FA gagal direset, silakan coba lagi.', 'danger');
            redirect('dashboard');
        }
        $this->session->set_userdata('2fa_verified', false);
        $this->template->set_message('2FA telah berhasil direset. Silakan atur ulang 2FA Anda.', 'success');
        redirect('dashboard');
    }

    public function confirm_setup_2fa()
    {
        $user = $this->_user_login();

        if ($this->input->post()) {
            if (!password_verify((string) $this->input->post('password'), $user->password)) {
                $this->session->set_flashdata('error', 'Password salah.');
                redirect('users/confirm_setup_2fa');
            }

            return $this->setup_2fa();
        }

        $this->template->render('confirm_setup_2fa', ['user' => $user]);
    }

    public function check_otp()
    {
        $ga = new PHPGangsta_GoogleAuthenticator();

        $otp    = $this->input->post('otp');
        $user   = $this->_user_login();
        $secret = $user->ga_secret;

        if (!$secret) {
            $this->session->set_flashdata('error', '2FA belum diaktifkan. Silakan aktifkan terlebih dahulu.');
            redirect('users/confirm_setup_2fa');
        }

        if (!$otp) {
            $this->session->set_flashdata('error', 'Kode OTP tidak boleh kosong.');
            $this->template->render('users/verify_2fa');
        }

        // Verifikasi kode OTP
        $checkResult = $ga->verifyCode($secret, $otp, 2); // toleransi waktu 2x30 detik

        if ($checkResult) {
            $this->session->set_userdata('2fa_verified', true);
            redirect('dashboard');
        } else {
            // Jika verifikasi gagal, tampilkan pesan error
            $this->session->set_userdata('2fa_verified', false);
            $this->session->set_flashdata('error', 'Kode OTP salah');
            $this->template->render('users/verify_2fa');
        }
    }
}
