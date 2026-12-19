<!doctype html>
<html>
<head>
    <title>Fee Summary Report</title>
    <!-- Latest compiled and minified CSS -->
    <!--<link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/css/bootstrap.min.css">
    <!-- jQuery library -->
    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.4.1/jquery.min.js"></script>
    <!-- Latest compiled JavaScript -->
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/js/bootstrap.min.js"></script>
    <style type="text/css">
        @font-face {
            font-family: "Report Font";
            src: url("/backend/Fonts/WhitneyHTF-Book.otf");
        }
        table {
            font-family: "Report Font", Arial, Helvetica, sans-serif !important;
            border-collapse: collapse;
            width: 95%;
        }

        table td, table th {
            border: 1px solid #060303;
            padding: 8px;
            font-size: 12px;
        }

        table td{
            font-family: "Report Font", Arial, Helvetica, sans-serif !important;
            font-weight: bold;
        }
        /* table tr:nth-child(even){background-color: #ddd;}

         table tr:hover {background-color: #ddd;}*/

        h1,h2,h3,h4,h5{
            font-family: "Report Font", Arial, Helvetica, sans-serif !important;
        }
        table th {
            font-family: "Report Font", Arial, Helvetica, sans-serif !important;
            padding-top: 6px;
            padding-bottom: 8px;
            text-align: left;
            font-weight: bold;
            /*background-color: #eeeaee;*/
        }
        footer { position: fixed; bottom: -45px; left: 0px; right: 0px; height: 50px; }
        p { page-break-after: always; }
        p:last-child { page-break-after: never; }
        @media print {
            #printpagebutton {
                display: none;
            }
        }
        .TABLE{
            font-family: "Report Font", Arial, Helvetica, sans-serif !important;
        }
        body{
            font-family: "Report Font", Arial, Helvetica, sans-serif !important;
            color: black;
        }
    </style>
<?php $this->load->view('layout/report_styles'); ?>
</head>
<body  class="school-report">
<div class="container" style="display: inline-flex;text-align: center; ">
    <div style="padding-left: 20px"><img src="<?php echo base_url() ?>uploads/school_content/logo/<?php echo $settinglist[0]['image']; ?>" alt="Trulli" width="85px" height="85px">
    </div>
    <div style="padding-left: 150px"> <h4 style=" text-align: center">
            <u><b><?php echo $school?>  </b></u>
        </h4>
        <h4 style="text-align: center"><b><b><u><?php
                        $dateObj   = DateTime::createFromFormat('!m', $month);
                        $monthName = $dateObj->format('F');
                        echo 'Fee Summary for the month of :'.' '.$monthName.'-'.$year?></u></b></h4>
    </div>
</div>
<div class="dataTable_wrapper TABLE">
    <table class="table" id="dataTables-example" align="center">
        <thead>
        <tr style="background-color: #ddd;">
            <th>
                <?php echo $this->lang->line('class'); ?>
            </th>
<!--            <th>-->
<!--                --><?php //echo $this->lang->line('section'); ?>
<!--            </th>-->
            <th>
                <?php echo 'Current' ?>
            </th>
            <th>
                <?php echo ('Arrears'); ?>
            </th>
           <!-- <th>
                <?php /*echo ('Previous month recive'); */?>
            </th><th>
                <?php /*echo ('Previous month fee'); */?>
            </th>-->
            <th>
                <?php echo ('Fine'); ?>
            </th>
            <th>
                <?php echo 'Total'; ?>
            </th>
            <th>
                <?php echo 'Received' ?>
            </th>
            <th>
                <?php echo 'Discount' ?>
            </th>
            <th>
                <?php echo 'Balance' ?>
            </th>
            <th>
                <?php echo 'New Admission' ?>
            </th>
            <th>
                <?php echo 'Recived Persentage' ?>
            </th>
            <th>
                <?php echo 'Remaning Persentage' ?>
            </th>
        </tr>
        </thead>
        <tbody>

        <?php $flag=true;$grd_current=0;$grd_arrears=0;$grd_fine=0;$grd_total=0;$grd_received=0;$grd_discount=0;$grd_balance=0;$grd_previous_received=0;$grd_previous_fee1=0;$sum=0;
//        print_r($class_section);
        foreach ($class as $key=>$classes) {

//            foreach ($section as $key => $sections) {
//            foreach ($class_section as $key => $class_sections) {
//                if($classes['id'] == $class_sections['class_id'] && $sections['id'] == $class_sections['section_id']){
                    $current = 0;
                $arrears = 0;
                $fine = 0;
                $total = 0;
                $received = 0;
            $discount=0;
                $balance = 0;
                $previous_received = 0;
                $previous_fine = 0;
                $previous_balance = 0;
                $previous_fee1 = 0;
                foreach ($student_due_fee as $key => $student) {
                    if ($classes['class'] == $student->class /*&& $sections['section'] == $student->section*/) {
                        $current += (is_numeric($student->totalfee) ? $student->totalfee : 0);
                        $arrears += (is_numeric($student->previous) ? $student->previous : 0);
                        $fine += (is_numeric($student->fine) ? $student->fine : 0);
                        $received += (is_numeric($student->deposit) ? $student->deposit : 0);
                        $discount += (is_numeric($student->discount) ? $student->discount : 0);
                        $previous_received += (is_numeric($student->previous_deposit) ? $student->previous_deposit : 0);
                        $previous_fee1 += (is_numeric($student->previous_monthfee) ? $student->previous_monthfee : 0);
                        $previous_fine += (is_numeric($student->previous_fine) ? $student->previous_fine : 0);
                        $previous_balance += (is_numeric($student->previous_balance) ? $student->previous_balance : 0);
                    }
                }
                $amount = 0;
                $count = 0;
                foreach ($newAdmission as $item) {
                    if ($classes['id'] == $item->class_id /*&& $sections['section'] == $student->section*/) {
                        $fee_deposits = json_decode(($item->amount_detail));
                        foreach ($fee_deposits as $fee_deposits_key => $fee_deposits_value) {
                            $y = date('Y', strtotime($fee_deposits_value->date));
                            $m = date('m', strtotime($fee_deposits_value->date));
                            if ($year == $y && $month == $m) {
                                $amount += $fee_deposits_value->amount;
                            }
                        }
                        $count++;
                    }
                }
                $total_amount = $current + $arrears + $fine;
                if ($total_amount > 0) {
                    $rec_persentage = (($received + $discount) / $total_amount) * 100;
                    $rem_persentage = (($total_amount - ($received + $discount)) / $total_amount) * 100;
                } else {
                    $rec_persentage = 0;
                    $rem_persentage = 0;
                }

                ?>
                <tr>
                    <td><?php echo $classes['class'] ?></td>
<!--                    <td>--><?php //echo $sections['section'] ?><!--</td>-->
                    <td><?php echo number_format($current) ?></td>
                    <td><?php echo number_format(/*((*/
                            $arrears/*+$previous_fine)-$previous_received)*/) ?></td>
                    <!-- <td><?php /*echo number_format($previous_received) */ ?></td>
                <td><?php /*echo number_format($previous_fee1) */ ?></td>-->
                    <td><?php echo number_format($fine) ?></td>
                    <td><?php echo number_format($current + $arrears + $fine) ?></td>
                    <td><?php echo number_format($received) ?></td>
                    <td><?php echo number_format($discount) ?></td>
                    <td><?php echo number_format((($current +/*((*/
                                $arrears/*+$previous_fine)-$previous_received)*/ + $fine) - ($received+$discount))) ?></td>
                    <td><?php echo number_format($amount) . '(' . $count . ')' ?></td>
                    <td><?php echo number_format(round($rec_persentage, 2), 2);?> %</td>
                    <td><?php echo number_format(round($rem_persentage, 2), 2);?> %</td>
                </tr>
                <?php
                $grd_current += $current;
                $grd_previous_received += $previous_received;
                $grd_previous_fee1 += $previous_fee1;
                $grd_arrears += (($arrears/*+$previous_fine)-$previous_received*/));
                $grd_fine += $fine;
                $grd_total += ($current + (($arrears/*+$previous_fine)-$previous_received*/)) + $fine);
                $grd_received += $received;
            $grd_discount+=$discount;
                $grd_balance += ($current + (($arrears/*+$previous_fine)-$previous_received*/)) + $fine) - ($received+$discount);
                $sum += $amount;

//            }
//        }}
        }
        if ($grd_total > 0) {
            $grd_rec_persentage = (($grd_received + $grd_discount) / $grd_total) * 100;
            $grd_rem_persentage = ($grd_balance / $grd_total) * 100;
        } else {
            $grd_rec_persentage = 0;
            $grd_rem_persentage = 0;
        }

        ?>
        <tr style="background-color: #ddd;">
<!--            <td><b></b></td>-->
            <td><b>Grand Total</b></td>
            <td><b><?php echo number_format($grd_current);?></b></td>
            <td><b><?php echo number_format($grd_arrears);?></b></td>
            <!--<td><b><?php /*echo number_format($grd_previous_received);*/?></b></td>
            <td><b><?php /*echo number_format($grd_previous_fee1);*/?></b></td>-->
            <td><b><?php echo number_format($grd_fine);?></b></td>
            <td><b><?php echo number_format($grd_total);?></b></td>
            <td><b><?php echo number_format($grd_received);?></b></td>
            <td><b><?php echo number_format($grd_discount);?></b></td>
            <td><b><?php echo number_format($grd_balance);?></b></td>
            <td><b><?php echo number_format($sum);?></b></td>
            <td><?php echo number_format(round($grd_rec_persentage, 2), 2);?> %</td>
            <td><?php echo number_format(round($grd_rem_persentage, 2), 2);?> %</td>
        </tr>
        </tbody>
    </table>
</div>
</body>
</html>