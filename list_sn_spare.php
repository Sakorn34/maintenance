<?php
require_once __DIR__ . '/includes/require_auth.php';
?><!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
	<meta http-equiv="Content-Type" content="text/html; charset=tis-620" />
</head>
<body>
	<?php
require_once __DIR__ . '/includes/mysql_odbc_compat.php';

	$search = "";
	if (isset($_GET['pd_sp1'])) {
		$search = $_GET['pd_sp1'];
	} else if (isset($_GET['pd_sp2'])) {
		$search = $_GET['pd_sp2'];
	} else if (isset($_GET['pd_sp3'])) {
		$search = $_GET['pd_sp3'];
	} else if (isset($_GET['pd_sp4'])) {
		$search = $_GET['pd_sp4'];
	} else if (isset($_GET['pd_sp5'])) {
		$search = $_GET['pd_sp5'];
	} else if (isset($_GET['pd_sp6'])) {
		$search = $_GET['pd_sp6'];
	}else if (isset($_GET['pd_sp7'])) {
		$search = $_GET['pd_sp7'];
	}else if (isset($_GET['pd_sp8'])) {
		$search = $_GET['pd_sp8'];
	}else if (isset($_GET['pd_mtn'])) {
		$search = $_GET['pd_mtn'];
	}
	//echo $search;
	?>

	<?php if (isset($search)) { ?>
		<option value="">Select SN</option> 
		<?php
		// เงื่อนไขรุ่นของเครื่องสำรอง (prepared) — includes/add_job_assist_helpers.php
		require_once __DIR__ . '/includes/add_job_assist_helpers.php';
		list($sp_cond, $sp_val) = mn_aj_spare_like($search);
		$sp_rows = mn_aj_rows($connect, 'SELECT sp_sn FROM spare WHERE ' . $sp_cond . ' AND sp_status = \'blank\' ORDER BY sp_id', 's', array($sp_val));
		foreach ($sp_rows as $result) {

		?>
			<option value="<?= htmlspecialchars($result['sp_sn'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($result['sp_sn'], ENT_QUOTES, 'UTF-8') ?></option>
		<?php } ?>
	<?php } else { ?>
			<option value="">Not Found</option>
	<?php } ?>
			<option value="Waiting for spare">Waiting for spare</option>
</body>

</html>