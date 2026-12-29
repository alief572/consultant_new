<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Employees extends Admin_Controller
{

	protected $viewPermission   = 'Master_Employee.View';

	public function __construct()
	{
		parent::__construct();
		$this->auth->restrict($this->viewPermission);
		$this->load->model('Employees/master_model');
		$this->load->model('Employees/employees_model');
	}

	public function index()
	{
		$data = array(
			'title'			=> 'Indeks Of Employees',
			'action'		=> 'index',
			'religi'		=> '0'
		);
		history('View Data Employees');
		$this->template->render('index', $data);
	}

	public function view($id = '')
	{
		$detail				= $this->employees_model->get_detail_employee($id);
		if (!$detail) {
			show_404();
		}

		$arr_Where			= '';
		$get_Data1			= $this->employees_model->getCompanies($arr_Where);
		$get_Data2			= $this->employees_model->getDivisions($arr_Where);
		$get_Data3			= $this->employees_model->getDepartments($arr_Where);
		$get_Data4			= $this->employees_model->getTitles($arr_Where);
		$get_Data5			= $this->employees_model->getPositions($arr_Where);
		$get_Data6			= $this->employees_model->getMarital($arr_Where);
		$get_Data7			= $this->employees_model->getIdfinger($arr_Where);
		$get_Data8			= $this->employees_model->getDivisionsHead($arr_Where);
		$Family_Type		= $this->master_model->getArray('hr_sentral.family_category', array(), 'kode', 'category');
		$Education_Type		= $this->master_model->getArray('hr_sentral.education_level', array(), 'kode', 'category');
		$detail_family		= $this->master_model->getArray('hr_sentral.family', array('employee_id' => $detail[0]->id));
		$detail_education	= $this->master_model->getArray('hr_sentral.educational', array('employee_id' => $detail[0]->id));
		// form_dropdown() tidak meng-escape teks pilihan.
		$data = array(
			'title'			=> 'Edit Employees',
			'action'		=> 'edit',
			'data_companies' => html_escape($get_Data1),
			'data_divisions' => html_escape($get_Data2),
			'data_department'  => html_escape($get_Data3),
			'data_title'  	=> html_escape($get_Data4),
			'data_position'  	=> html_escape($get_Data5),
			'data_marital'  	=> html_escape($get_Data6),
			'data_idfinger'  	=> html_escape($get_Data7),
			'data_divisions_head'  	=> html_escape($get_Data8),
			'row'				=> $detail,
			'family_type'		=> html_escape($Family_Type),
			'rows_family'		=> $detail_family,
			'education_type'	=> html_escape($Education_Type),
			'rows_education'		=> $detail_education
		);

		$this->template->render('view', $data);
	}

	public function get_data_employees() {
		$this->employees_model->get_data_employees();
	}
}
