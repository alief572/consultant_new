<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Divisions extends Admin_Controller
{
	protected $viewPermission   = 'Master_Department.View';

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('Divisions/master_model');
		$this->load->model('Divisions/divisions_model');
	}

	public function index()
	{
		$data = array(
			'title'			=> 'Indeks Of Divisions',
			'action'		=> 'index'
		);
		$this->template->render('index', $data);
	}

	public function view($id = '')
	{
		// getData() mengembalikan semua baris bila ID kosong.
		$detail				= ($id === '') ? array() : $this->master_model->getData('hr_sentral.divisions', 'id', $id);
		if (!$detail) {
			show_404();
		}

		$arr_Where			= '';
		$get_Data			= $this->master_model->getCompanies($arr_Where);
		$data = array(
			'title'			=> 'Edit Divisions',
			'action'		=> 'edit',
			'data_companies' => html_escape($get_Data), // form_dropdown() tidak meng-escape teks pilihan
			'row'			=> $detail
		);

		$this->template->render('view', $data);
	}

	public function get_data_divisions()
	{
		$this->divisions_model->get_data_divisions();
	}
}
