<?php global $SERVER_ROOT;
include_once(__DIR__ . '/config/symbini.php');

$token = $_SESSION['GLOBUS_ACCESS_TOKEN'] ?? false;

// $KU = '67d70bc9-c47a-4583-8a56-5edc02d263ec';
$KU = 'da7a1e0e-98bf-422b-a35b-eb52dcacb8e3';
$DEST_PATH = '/media/from_asu/';
// $BIOKIC = '41e1992f-2c60-40cd-ae74-918c51f3222d';
$BIOKIC = '75fa2ad1-ff09-49ea-97f0-7148ff0f1a16';
$SRC_PATH = '/output/tars/';

function transfer_files(string $source, string $destination, $submission_id, $files) {
	$transfer_body = [
		'DATA_TYPE' => 'transfer',
		'source_endpoint' => $source,
		'destination_endpoint' => $destination,
		'submission_id' => $submission_id,
		'DATA' => $files,
		'verify_checksum' => true,
		'preserve_timestamp' => true,
	];

	return transfer_api('/transfer', [
		CURLOPT_CUSTOMREQUEST => 'POST',
		CURLOPT_POSTFIELDS => json_encode($transfer_body),
		CURLOPT_HTTPHEADER => [
			'Content-Type: application/json' 
		]
	]);
}

function get_submission_id() {
	try {
		$response = json_decode(transfer_api('/submission_id'));
		return $response->value;
	} catch(Throwable $th) {
		var_dump($th->getMessage());
		return false;
	}
}

function file_to_transfers(array|object $files) {
	global $DEST_PATH, $SRC_PATH;

	if(!is_array($files)) {
		$files = [ $files ];
	}

	$convertedFiles = [];

	foreach($files as $file) {
		$convertedFiles[] = [
			'DATA_TYPE' => 'transfer_item',
			'source_path' => $SRC_PATH . $file->name,
			'destination_path' => $DEST_PATH . $file->name,
		];
	}

	return $convertedFiles;
}

function list_files($collection_id, array $params =	[]) {
	$url = '/operation/endpoint/' . $collection_id . '/ls';

	if(!empty($params)) {
		$url .= '?' . http_build_query($params);
	}

	return transfer_api($url, [
		CURLOPT_CUSTOMREQUEST => 'GET',
	]);
}

function transfer_api($url, $options= []) {
	$BASE_URL = 'https://transfer.api.globusonline.org/v0.10';
	$AUTH_HEADER = 'Bearer ' . $_SESSION['GLOBUS_ACCESS_TOKEN']
		->other_tokens[0]
		->access_token;

	$ch = curl_init();

	if(isset($options[CURLOPT_HTTPHEADER]) ) {
		array_push($options[CURLOPT_HTTPHEADER], 'Authorization: ' . $AUTH_HEADER);
	} else {
		curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: ' . $AUTH_HEADER]);
	}

	curl_setopt_array($ch, [
		CURLOPT_URL => $BASE_URL . $url,
		CURLOPT_RETURNTRANSFER => true,
	]);

	if(count($options) > 0) {
		curl_setopt_array($ch, $options);
	}

	$response = curl_exec($ch);
	return $response;
}

?>
<!DOCTYPE html>
<html lang="en">
	<head>
		<meta charset="UTF-8">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title></title>
		<link href="css/style.css" rel="stylesheet">
		<?php include_once($SERVER_ROOT . '/includes/head.php') ?>
	</head>
	<body>
	<?php if(!$token || (is_array($token) && isset($token['error']))): ?>
		<?php if(is_array($token) && isset($token['error'])): ?>
		<div style="background-color:red; color: white; padding:1rem;">
			<?= $token['error']?>
		</div>
		<?php endif ?>	

		<div style="display:flex; justify-content: center; align-items:center; height:100vh;">
		<form action="<?= $GLOBALS['CLIENT_ROOT'] . '/callback.php' ?>">
			<h2>Globus Media Transfer Tool</h2>
			<button style="margin: auto;" class="button" type="submit">Globus Login Required</button>
		</form>
		</div>
	<?php else: ?>
		<?php
		$src_files = json_decode(list_files($BIOKIC, ['path' => $SRC_PATH, 'filter' => 'name:~*.tar']));
		$dest_files = json_decode(list_files($KU, ['path' => $DEST_PATH, 'filter' => 'name:~*.tar']));

		$already_transfered = [];
		$transfer_queue = [];

		$bytesTransfered = 0;

		$totalFileCount = count($src_files->DATA);
		$totalBytes = 0;

		foreach($dest_files->DATA as $file) {
			$already_transfered[$file->name] = $file->size;
			$bytesTransfered += $file->size;
		}

		foreach($src_files->DATA as $file) {
			if(!array_key_exists($file->name, $already_transfered)) {
				$transfer_queue[] =	 $file;
			}

			$totalBytes += $file->size;
		}

		$transferedCount = count($already_transfered);

		$batchCount = 0;
		if($_POST['queue']) {
			for($i=0; $i < 10; $i++) {
				$submission_id = get_submission_id();
				$files = file_to_transfers(array_slice($transfer_queue, $i * 10, ($i + 1) * 10));
				$response = transfer_files($BIOKIC, $KU, $submission_id, $files);
				$batchCount++;
			}
		}
		?>

		<div style="display:flex; justify-content: center; align-items:center; height:100vh;">
		<form method="POST" action="<?= $GLOBALS['CLIENT_ROOT'] . '/globus_transfer.php' ?>">
			<h2>Globus Media Transfer Tool</h2>

			<h3>Files Transfered</h3>
			<div>
				<div style="position:relative; height:2rem; background-color: lightgrey">
					<div style="position:absolute;height:2rem;background-color: var(--bright-color); width: <?= intval(($transferedCount/$totalFileCount)  * 100) ?>%;"></div>
					<div style="position:absolute;z-index:1; display:flex;width:100%;height:100%;justify-content:center;align-items:center;">
						<div><?= $transferedCount?>/<?= $totalFileCount ?> Files</div>
					</div>
				</div>
			</div>

			<h3>Bytes Transfered</h3>
			<div style="margin-bottom: 1rem;">
				<div style="position:relative; height:2rem; background-color: lightgrey">
					<div style="position:absolute;height:2rem;background-color: var(--bright-color); width: <?= intval(($bytesTransfered/$totalBytes) * 100) ?>%;"></div>
					<div style="position:absolute;z-index:1; display:flex;width:100%;height:100%;justify-content:center;align-items:center;">
						<div><?= number_format($bytesTransfered / (1024 * 1024 * 1024),2, '.', '') ?>/<?= number_format($totalBytes / (1024 * 1024 * 1024), 2, '.', '')?> GB</div>
					</div>
				</div>
			</div>
			<?php if($batchCount > 0): ?>
			<div style="margin-bottom:1rem;">
				<?= $batchCount * 10 . ' files queued for transfer' ?>
			</div>
			<?php endif ?>
			<div>
			</div>
			<input type="hidden" name="queue" value="1"/>
				<button style="margin: auto;" class="button" type="submit">
					<!-- Add <?= count($transfer_queue)?> files to Transfer Queue -->
					Add 100 files to the transfer queue
				</button>
		</form>
		</div>
	<?php endif ?>	
	</body>
</html>
