<?php

error_reporting(E_ALL);

require_once (dirname(__FILE__) . '/elastic.php');

$since = date('Y-m-d', time());

if (isset($_GET['since']))
{
	$since = $_GET['since'];
	
	// Check format
	if (preg_match('/^[0-9]{4}\-[0-9]{2}\-[0-9]{2}$/', $since))
	{
	}
	else
	{
		$since = date('Y-m-d', time());
	}
}

$callback = '';

if (isset($_GET['callback']))
{
	$callback = $_GET['callback'];
}

$obj = new stdclass;
$obj->since = $since;
$obj->count = 0;
$obj->items = array();

// Interpret the date as midnight UTC (stored timestamps are Unix epoch seconds)
$timestamp = strtotime($since . ' 00:00:00 UTC');

// Get distinct items with at least one article modified since timestamp.
// Use a composite aggregation (paged) rather than raw article hits, as a capped
// number of hits silently drops items once many articles have been modified.
$after_key = null;

do
{
	$query = array(
		'size' => 0,
		'query' => array(
			'range' => array(
				'search_data.modified' => array('gte' => $timestamp)
			)
		),
		'aggs' => array(
			'items' => array(
				'composite' => array(
					'size' => 1000,
					'sources' => array(
						array('item' => array('terms' => array('field' => 'search_data.item')))
					)
				)
			)
		)
	);
	
	if ($after_key)
	{
		$query['aggs']['items']['composite']['after'] = $after_key;
	}
	
	$resp = $elastic->send('POST', '_search', $post_data = json_encode($query));
	$response_obj = json_decode($resp);
	
	if (!isset($response_obj->aggregations->items->buckets))
	{
		break;
	}
	
	foreach ($response_obj->aggregations->items->buckets as $bucket)
	{
		$obj->items[] = $bucket->key->item;
	}
	
	$after_key = isset($response_obj->aggregations->items->after_key) ? $response_obj->aggregations->items->after_key : null;
	
} while ($after_key && count($response_obj->aggregations->items->buckets) > 0);

$obj->items = array_values(array_unique($obj->items));

$obj->count = count($obj->items);

header('Content-type: text/plain');
if ($callback != '')
{
	echo $callback .'(';
}

echo json_encode($obj, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

if ($callback != '')
{
	echo ')';
}

?>

