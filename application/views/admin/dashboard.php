<link rel="stylesheet" href="<?php echo base_url(); ?>backend/custom/dashboard.css?v=1">

<div class="content-wrapper school-dashboard">

    <section class="content" aria-label="School dashboard">
        <header class="dashboard-heading">
            <div>
                <h1>Dashboard</h1>
                <p>School operations overview</p>
            </div>
            <div class="dashboard-period"><span>Today</span><time datetime="<?php echo date('Y-m-d'); ?>"><?php echo date('j M Y'); ?></time></div>
        </header>

        <div class="row">

            <div class="col-md-12">

                <?php

                foreach ($notifications as $notice_key => $notice_value) {

                ?>
                    <div class="dashalert alert alert-success alert-dismissible" role="alert">

                        <button type="button" class="alertclose close close_notice" data-dismiss="alert" aria-label="Close" data-noticeid="<?php echo $notice_value->id; ?>"><span aria-hidden="true">&times;</span></button>

                        <a href="<?php echo site_url('admin/notification') ?>"><?php echo $notice_value->title; ?></a>

                    </div>

                <?php

                }

                ?>

            </div>

            <?php
            $currency_symbol = $this->customlib->getSchoolCurrencyFormat();
            $format_dashboard_amount = static function ($amount, $decimals = 2) {
                return number_format((float) $amount, $decimals, '.', ',');
            };
            ?>
            <div class="col-md-12">

                <div class="row dashboard-metrics">

                    <?php if ($this->rbac->hasPrivilege('Monthly fees_collection_widget', 'can_view')) { ?>
                        <!-- Total Receivable Fee Box -->
                        <div class="col col-lg col-md-4 col-sm-6 col-xs-12 dashboard-metric">
                            <div class="small-box bg-blue">
                                <div class="inner">
                                    <h3><?php echo $currency_symbol . $format_dashboard_amount(isset($total_receivable_fee) ? $total_receivable_fee : 0); ?></h3>

                                    <p>Total Receivable Fee</p>
                                </div>
                                <div class="icon">
                                    <i class="fa fa-money"></i>
                                </div>
                                <a href="<?php echo site_url('studentfee/fee_summary_report_view') ?>" target="_blank" class="small-box-footer" aria-label="Manage total receivable fees report">Manage <i class="fa fa-arrow-circle-right"></i></a>
                            </div>
                        </div>

                        <!-- Monthly Fees Collection Box -->
                        <div class="col col-lg col-md-4 col-sm-6 col-xs-12 dashboard-metric">
                            <div class="small-box bg-aqua">
                                <div class="inner">
                                    <h3><?php echo $currency_symbol . $format_dashboard_amount($month_collection); ?></h3>

                                    <p><?php echo $this->lang->line('monthly_fees_collection'); ?></p>
                                </div>
                                <div class="icon">
                                    <i class="fa fa-money"></i>
                                </div>
                                <a href="<?php echo site_url('studentfee/collection_report_dashboard') ?>" target="_blank" class="small-box-footer" aria-label="Manage monthly fee collection report">Manage <i class="fa fa-arrow-circle-right"></i></a>
                            </div>
                        </div>

                        <!-- Total Remaining Balance Box -->
                        <div class="col col-lg col-md-4 col-sm-6 col-xs-12 dashboard-metric">
                            <div class="small-box bg-orange">
                                <div class="inner">
                                    <?php
                                    $remaining_balance = isset($total_remaining_balance) ? floatval($total_remaining_balance) : 0;
                                    ?>
                                    <h3><?php echo $currency_symbol . $format_dashboard_amount($remaining_balance); ?></h3>

                                    <p>Total Remaining Balance</p>
                                </div>
                                <div class="icon">
                                    <i class="fa fa-money"></i>
                                </div>
                                <a href="<?php echo site_url('studentfee/pendingFeeReportView') ?>" target="_blank" class="small-box-footer" aria-label="Manage remaining fee balance report">Manage <i class="fa fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                    <?php } ?>

                    <?php if ($this->rbac->hasPrivilege('monthly_expense_widget', 'can_view')) { ?>
                        <div class="col col-lg col-md-4 col-sm-6 col-xs-12 dashboard-metric">
                            <div class="small-box bg-green">
                                <div class="inner">
                                    <h3><?php echo $currency_symbol . $format_dashboard_amount($month_expense); ?></h3>

                                    <p><?php echo $this->lang->line('monthly_expenses'); ?></p>
                                </div>
                                <div class="icon">
                                    <i class="fa fa-money"></i>
                                </div>
                                <a href="<?php echo site_url('report/expense_dashboard') ?>" target="_blank" class="small-box-footer" aria-label="Manage monthly expenses report">Manage <i class="fa fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                    <?php } ?>

                    <?php if ($this->rbac->hasPrivilege('monthly_expense_widget', 'can_view')) { ?>
                        <div class="col col-lg col-md-4 col-sm-6 col-xs-12 dashboard-metric">
                            <div class="small-box bg-teal">
                                <div class="inner">
                                    <h3><?php echo $currency_symbol . $format_dashboard_amount($month_income); ?></h3>

                                    <p><?php echo 'Monthly Income'; ?></p>
                                </div>
                                <div class="icon">
                                    <i class="fa fa-money"></i>
                                </div>
                                <a href="<?php echo site_url('report/income_dashboard') ?>" target="_blank" class="small-box-footer" aria-label="Manage monthly income report">Manage <i class="fa fa-arrow-circle-right"></i></a>
                            </div>
                        </div>

                    <?php } ?>

                    <?php if ($this->rbac->hasPrivilege('student_count_widget', 'can_view')) { ?>
                        <div class="col col-lg col-md-4 col-sm-6 col-xs-12 dashboard-metric">
                            <div class="small-box bg-yellow">
                                <div class="inner">
                                    <h3><?php echo number_format((int) $total_students, 0, '.', ','); ?></h3>

                                    <p><?php echo $this->lang->line('student'); ?>(s)</p>
                                </div>
                                <div class="icon">
                                    <i class="fa fa-id-card"></i>
                                </div>
                                <a href="<?php echo site_url('student/classStrengthReportPDF') ?>" target="_blank" class="small-box-footer" aria-label="Manage student strength report">Manage <i class="fa fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                    <?php } ?>

                    <!-- Pending Annual Charges Widget -->
                    <?php if ($this->rbac->hasPrivilege('pending_annual_charges_widget', 'can_view') && isset($pending_annual_charges) && is_array($pending_annual_charges)): ?>
                        <div class="col col-lg col-md-4 col-sm-6 col-xs-12 dashboard-metric">
                            <div class="small-box bg-red">
                                <div class="inner">
                                    <h3><?php echo isset($pending_annual_charges['total_amount']) ? $currency_symbol . $format_dashboard_amount($pending_annual_charges['total_amount']) : $currency_symbol . '0.00'; ?></h3>

                                    <p>Pending Annual Charges</p>
                                </div>
                                <div class="icon">
                                    <i class="fa fa-calendar"></i>
                                </div>
                                <a href="<?php echo site_url('admin/admin/pendingAnnualChargesPDF') ?>" target="_blank" class="small-box-footer" aria-label="View report: pending annual charges">View Report <i class="fa fa-arrow-circle-right"></i></a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($this->rbac->hasPrivilege('staff_role_count_widget', 'can_view')) {

                    ?>
                        <div class="col-lg-3 col-xs-6" style="display:none;">
                            <?php foreach ($roles as $key => $value) {

                            ?>
                                <!-- small box -->
                                <div class="small-box bg-red">
                                    <div class="inner">
                                        <h3><?php echo number_format((int) $value, 0, '.', ','); ?></h3>
                                        <p><?php echo $key; ?>(s)</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fa fa-users"></i>
                                    </div>
                                    <a href="<?php echo site_url('admin/staff') ?>" class="small-box-footer" aria-label="Manage staff directory report">Manage <i class="fa fa-arrow-circle-right"></i></a>
                                </div>
                                <?php break; ?>

                            <?php } ?>
                        </div>
                    <?php } ?>
                </div>
            </div>

            <div class="col-md-12">

                <div class="row dashboard-overviews">
                    <?php if ($this->rbac->hasPrivilege('Monthly fees_collection_widget', 'can_view')) { ?>
                        <div class="col-lg-6">
                            <div class="box box-info">
                                <div class="box-header">
                                    <i class="fa fa-money"></i>
                                    <h3 class="box-title">Fees Overview</h3>
                                    <a href="<?php echo base_url('student/classFeeCollectionReportPDF') ?>" target="_blank" class="btn btn-info">Report</a>

                                </div>
                                <div class="box-body">


                                    <div class="col-md-12 col-sm-12">

                                        <div class="topprograssstart">
                                            <h5 class="pro-border pb10"><?php echo $this->lang->line('fees') . " " . $this->lang->line('overview') ?></h5>
                                            <p class="text-uppercase mt10 clearfix"><?php echo $fees_overview['total_unpaid'] + $fees_overview['total_partial']; ?> <?php echo $this->lang->line('unpaid'); ?><span class="pull-right"><?php echo round($fees_overview['unpaid_progress'] + $fees_overview['partial_progress'], 2); ?>%</span>
                                            </p>
                                            <div class="progress-group">
                                                <div class="progress progress-minibar">
                                                    <div class="progress-bar" style="width: <?php echo $fees_overview['unpaid_progress'] + $fees_overview['partial_progress']; ?>%"></div>
                                                </div>
                                            </div>

                                            <p class="text-uppercase mt10 clearfix" hidden><?php echo $fees_overview['total_partial']; ?> <?php echo $this->lang->line('partial'); ?><span class="pull-right"><?php echo round($fees_overview['partial_progress'], 2); ?>%</span>
                                            </p>
                                            <div class="progress-group" hidden>
                                                <div class="progress progress-minibar">
                                                    <div class="progress-bar progress-bar-aqua" style="width: <?php echo $fees_overview['partial_progress']; ?>%"></div>
                                                </div>
                                            </div>

                                            <p class="text-uppercase mt10 clearfix"><?php echo $fees_overview['total_paid']; ?> <?php echo $this->lang->line('paid'); ?><span class="pull-right"><?php echo round($fees_overview['paid_progress'], 2); ?>%</span>
                                            </p>
                                            <div class="progress-group">
                                                <div class="progress progress-minibar">
                                                    <div class="progress-bar progress-bar-aqua" style="width: <?php echo $fees_overview['paid_progress']; ?>%"></div>
                                                </div>
                                            </div>
                                        </div><!--./topprograssstart-->

                                    </div>
                                </div>
                            </div>

                        </div>
                    <?php
                    }

                    if ($this->rbac->hasPrivilege('Monthly fees_collection_widget', 'can_view')) { ?>
                        <div class="col-lg-6">
                            <div class="box box-info">
                                <div class="box-header">
                                    <i class="fa fa-users"></i>
                                    <h3 class="box-title">Student Today's Attendance</h3>
                                    <a href="<?php echo base_url('student/classAttReportPDF') ?>" target="_blank" class="btn btn-info">Report</a>
                                </div>
                                <div class="box-body">
                                    <div class="col-md-12 col-sm-12">
                                        <div class="topprograssstart">
                                            <p class="text-uppercase mt10 clearfix"><?php echo $attendence_data['total_present']; ?> <?php echo $this->lang->line('present'); ?><span class="pull-right"><?php echo $attendence_data['present']; ?></span>
                                            </p>
                                            <div class="progress-group">
                                                <div class="progress progress-minibar">
                                                    <div class="progress-bar" style="width: <?php echo $attendence_data['present']; ?>"></div>
                                                </div>
                                            </div>

                                            <p class="text-uppercase mt10 clearfix"><?php echo $attendence_data['total_late']; ?> <?php echo $this->lang->line('late') ?><span class="pull-right"><?php echo $attendence_data['late']; ?></span>
                                            </p>
                                            <div class="progress-group">
                                                <div class="progress progress-minibar">
                                                    <div class="progress-bar" style="width: <?php echo $attendence_data['late']; ?>"></div>
                                                </div>
                                            </div>
                                            <p class="text-uppercase mt10 clearfix"><?php echo $attendence_data['total_absent']; ?> <?php echo $this->lang->line('absent'); ?><span class="pull-right"><?php echo $attendence_data['absent']; ?></span>
                                            </p>
                                            <div class="progress-group">
                                                <div class="progress progress-minibar">
                                                    <div class="progress-bar" style="width: <?php echo $attendence_data['absent']; ?>"></div>
                                                </div>
                                            </div>
                                            <p class="text-uppercase mt10 clearfix"><?php echo $attendence_data['total_half_day']; ?> <?php echo $this->lang->line('half_day'); ?><span class="pull-right"><?php echo $attendence_data['half_day']; ?></span>
                                            </p>
                                            <div class="progress-group">
                                                <div class="progress progress-minibar">
                                                    <div class="progress-bar" style="width: <?php echo $attendence_data['half_day']; ?>"></div>
                                                </div>
                                            </div>
                                        </div><!--./topprograssstart-->

                                    </div>
                                </div>
                            </div>
                        </div><!--./col-md-3-->
                    <?php
                    } ?>
                </div>
            </div>
            <div class="col-md-12">
                <div class="row">
                    <?php
                    $dashboard_chart_data = (isset($dashboard_charts) && is_array($dashboard_charts)) ? $dashboard_charts : array();
                    $chart_months = isset($dashboard_chart_data['months']) ? $dashboard_chart_data['months'] : array();
                    $chart_income = isset($dashboard_chart_data['income']) ? $dashboard_chart_data['income'] : array();
                    $chart_expenses = isset($dashboard_chart_data['expenses']) ? $dashboard_chart_data['expenses'] : array();
                    $chart_fees = isset($dashboard_chart_data['fees']) ? $dashboard_chart_data['fees'] : array();
                    $chart_classes = isset($dashboard_chart_data['classes']) ? $dashboard_chart_data['classes'] : array();
                    $chart_staff_days = isset($dashboard_chart_data['staff_days']) ? $dashboard_chart_data['staff_days'] : array();
                    $chart_staff_percent = isset($dashboard_chart_data['staff_percent']) ? $dashboard_chart_data['staff_percent'] : array();
                    ?>
                    <div class="col-md-8">
                        <div class="box dashboard-chart-card">
                            <div class="box-header"><h3 class="box-title">Monthly Comparison</h3></div>
                            <div class="box-body">
                                <div class="dashboard-chart-legend"><span><i style="background:#64748b"></i>Income</span><span><i style="background:#b36d40"></i>Expense</span><span><i style="background:#17684f"></i>Fees</span></div>
                                <canvas id="dashboardMonthlyComparison" class="dashboard-chart-canvas"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="box dashboard-chart-card">
                            <div class="box-header"><h3 class="box-title">Fees Collection &amp; Expenses</h3></div>
                            <div class="box-body">
                                <div class="dashboard-chart-legend"><span><i style="background:#17684f"></i>Fees Collected</span><span><i style="background:#b36d40"></i>Expenses</span></div>
                                <canvas id="dashboardFeesExpenses" class="dashboard-chart-canvas"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="box dashboard-chart-card">
                            <div class="box-header"><h3 class="box-title">Student Attendance by Class</h3></div>
                            <div class="box-body">
                                <div class="dashboard-chart-legend"><span><i style="background:#17684f"></i>Present</span><span><i style="background:#a8792f"></i>Late</span><span><i style="background:#b55650"></i>Absent</span></div>
                                <canvas id="dashboardStudentAttendance" class="dashboard-chart-canvas"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="box dashboard-chart-card">
                            <div class="box-header"><h3 class="box-title">Teacher Attendance</h3></div>
                            <div class="box-body">
                                <div class="dashboard-chart-legend"><span><i style="background:#17684f"></i>Present %</span></div>
                                <canvas id="dashboardTeacherAttendance" class="dashboard-chart-canvas"></canvas>
                            </div>
                        </div>
                    </div>
                    <!-- Quick Links - Full Width Modern Design -->
                    <div class="col-md-12 quicklinks-container">
                        <div class="quicklinks-box">
                            <div class="quicklinks-header">
                                <i class="fa fa-link"></i>
                                <h3 class="box-title">Quick Links</h3>
                            </div>
                            <div class="quicklinks-grid">
                                <a class="quicklink-card color-1" href="<?php echo base_url(); ?>admin/users/logindetailreport">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-key"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('student') . " Login Credential"; ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-2" href="<?php echo base_url(); ?>studentfee">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-money"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('collect_fees'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-3" href="<?php echo base_url(); ?>admin/income">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-plus-circle"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('add_income'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-4" href="<?php echo base_url(); ?>admin/expense">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-credit-card"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('add_expense'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-5" href="<?php echo base_url(); ?>admin/stuattendence">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-clock-o"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('student_attendance'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-6" href="<?php echo base_url(); ?>admin/staffattendance">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-calendar-check-o"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('staff_attendance'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-7" href="<?php echo base_url(); ?>admin/staff">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-users"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('staff_directory'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-8" href="<?php echo base_url(); ?>admin/exam">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-file-text"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('exam_list'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-9" href="<?php echo base_url(); ?>admin/examschedule">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-calendar"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('exam_schedule'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-10" href="<?php echo base_url(); ?>admin/timetable">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-table"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('class_timetable'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-11" href="<?php echo base_url(); ?>admin/mailsms/compose">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-envelope"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('send_email_/_sms'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-12" href="<?php echo base_url(); ?>admin/complaint">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-exclamation-circle"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('complain'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-13" href="<?php echo base_url(); ?>admin/content">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-upload"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('upload_content'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-14" href="<?php echo base_url(); ?>admin/notification">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-bell"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('notice_board'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>

                                <a class="quicklink-card color-15" href="<?php echo base_url(); ?>admin/itemstock">
                                    <div class="quicklink-icon">
                                        <i class="fa fa-cube"></i>
                                    </div>
                                    <div class="quicklink-content">
                                        <p class="quicklink-title"><?php echo $this->lang->line('add_item_stock'); ?></p>
                                    </div>
                                    <i class="fa fa-arrow-right quicklink-arrow"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php if ($this->rbac->hasPrivilege('exam_group', 'can_view')) { ?>
                <?php
                $quick_exam_widget_data = (isset($quick_exam_widget) && is_array($quick_exam_widget)) ? $quick_exam_widget : array();
                $quick_exam_rows = isset($quick_exam_widget_data['rows']) ? $quick_exam_widget_data['rows'] : array();
                $quick_exam_total_tests = isset($quick_exam_widget_data['total_tests']) ? (int) $quick_exam_widget_data['total_tests'] : 0;
                $quick_exam_completed_tests = isset($quick_exam_widget_data['completed_tests']) ? (int) $quick_exam_widget_data['completed_tests'] : 0;
                $quick_exam_pending_tests = isset($quick_exam_widget_data['pending_tests']) ? (int) $quick_exam_widget_data['pending_tests'] : 0;
                ?>
            <?php } ?>
        </div>

</div>

<div id="newEventModal" class="modal fade " role="dialog">

    <div class="modal-dialog modal-dialog2 modal-lg">

        <div class="modal-content">

            <div class="modal-header">

                <button type="button" class="close" data-dismiss="modal">&times;</button>

                <h4 class="modal-title"><?php echo "Add New Event"; ?></h4>

            </div>

            <div class="modal-body">



                <div class="row">

                    <form role="form" id="addevent_form" method="post" enctype="multipart/form-data" action="">

                        <div class="form-group col-md-12">

                            <label for="exampleInputEmail1"><?php echo $this->lang->line('event'); ?> <?php echo $this->lang->line('title'); ?></label>

                            <input class="form-control" name="title" id="input-field">

                            <span class="text-danger"><?php echo form_error('title'); ?></span>



                        </div>



                        <div class="form-group col-md-12">

                            <label for="exampleInputEmail1"><?php echo $this->lang->line('description'); ?></label>

                            <textarea name="description" class="form-control" id="desc-field"></textarea>
                        </div>

                        <div class="form-group col-md-12">

                            <label for="exampleInputEmail1"><?php echo $this->lang->line('event'); ?> <?php echo $this->lang->line('date'); ?></label>

                            <div class="input-group">

                                <div class="input-group-addon">

                                    <i class="fa fa-calendar"></i>

                                </div>

                                <input type="text" autocomplete="off" name="event_dates" class="form-control pull-right" id="date-field">

                            </div>

                            <!-- <input class="form-control" type="text" autocomplete="off"  name="event_dates" id="date-field"> -->
                        </div>

                        <div class="form-group col-md-12">

                            <label for="exampleInputEmail1"><?php echo $this->lang->line('event'); ?> <?php echo $this->lang->line('color'); ?></label>

                            <input type="hidden" name="eventcolor" autocomplete="off" id="eventcolor" class="form-control">

                        </div>

                        <div class="form-group col-md-12">

                            <?php //print_r($event_colors)  
                            ?>



                            <?php

                            $i = 0;

                            $colors = '';

                            foreach ($event_colors as $color) {

                                $color_selected_class = 'cpicker-small';

                                if ($i == 0) {

                                    $color_selected_class = 'cpicker-big';
                                }

                                $colors .= "<div class='calendar-cpicker cpicker " . $color_selected_class . "' data-color='" . $color . "' style='background:" . $color . ";border:1px solid " . $color . "; border-radius:100px'></div>";

                                //   echo $colors ;

                                $i++;
                            }

                            echo '<div class="cpicker-wrapper">';

                            echo $colors;

                            echo '</div>';

                            ?>

                        </div>



                        <div class="form-group col-md-12">

                            <label for="exampleInputEmail1"><?php echo $this->lang->line('event'); ?> <?php echo $this->lang->line('type'); ?></label>

                            <br />

                            <label class="radio-inline">



                                <input type="radio" name="event_type" value="public" id="public"><?php echo $this->lang->line('public'); ?>

                            </label>

                            <label class="radio-inline">



                                <input type="radio" name="event_type" value="private" checked id="private"><?php echo $this->lang->line('private'); ?>

                            </label>

                            <label class="radio-inline">



                                <input type="radio" name="event_type" value="sameforall" id="public"><?php echo $this->lang->line('all'); ?> <?php echo $role ?>

                            </label>

                            <label class="radio-inline">



                                <input type="radio" name="event_type" value="protected" id="public"><?php echo $this->lang->line('protected'); ?>

                            </label>
                        </div>



                        <div class="col-xs-12 col-sm-12 col-md-12 col-lg-12">

                            <input type="submit" class="btn btn-primary submit_addevent pull-right" value="<?php echo $this->lang->line('save'); ?>">
                        </div>
                    </form>

                </div>



            </div>

        </div>

    </div>

</div>

<div id="viewEventModal" class="modal fade " role="dialog">

    <div class="modal-dialog modal-dialog2 modal-lg">

        <div class="modal-content">

            <div class="modal-header">

                <button type="button" class="close" data-dismiss="modal">&times;</button>

                <h4 class="modal-title"><?php echo "View Event"; ?></h4>

            </div>

            <div class="modal-body">



                <div class="row">

                    <form role="form" method="post" id="updateevent_form" enctype="multipart/form-data" action="">

                        <div class="form-group col-md-12">

                            <label for="exampleInputEmail1"><?php echo $this->lang->line('event') ?><?php echo $this->lang->line('title') ?></label>

                            <input class="form-control" name="title" placeholder="Event Title" id="event_title">

                        </div>

                        <div class="form-group col-md-12">

                            <label for="exampleInputEmail1"><?php echo $this->lang->line('description') ?></label>

                            <textarea name="description" class="form-control" placeholder="Event Description" id="event_desc"></textarea>
                        </div>

                        <div class="form-group col-md-12">

                            <label for="exampleInputEmail1"><?php echo $this->lang->line('event') ?><?php echo $this->lang->line('date') ?></label>

                            <div class="input-group">

                                <div class="input-group-addon">

                                    <i class="fa fa-calendar"></i>

                                </div>

                                <input type="text" autocomplete="off" name="eventdates" class="form-control pull-right" id="eventdates">

                            </div>

                            <!-- <input class="form-control" type="text" autocomplete="off" name="eventdates" placeholder="Event Dates" id="eventdates"> -->
                        </div>

                        <input type="hidden" name="eventid" id="eventid">

                        <div class="form-group col-md-12">

                            <label for="exampleInputEmail1"><?php echo $this->lang->line('event') ?><?php echo $this->lang->line('color') ?></label>

                            <input type="hidden" name="eventcolor" autocomplete="off" placeholder="Event Color" id="event_color" class="form-control">

                        </div>

                        <div class="form-group col-md-12">

                            <?php //print_r($event_colors)  
                            ?>



                            <?php

                            $i = 0;

                            $colors = '';

                            foreach ($event_colors as $color) {

                                $colorid = trim($color, "#");

                                // print_r($colorid);

                                $color_selected_class = 'cpicker-small';

                                if ($i == 0) {

                                    $color_selected_class = 'cpicker-big';
                                }

                                $colors .= "<div id=" . $colorid . " class='calendar-cpicker cpicker " . $color_selected_class . "' data-color='" . $color . "' style='background:" . $color . ";border:1px solid " . $color . "; border-radius:100px'></div>";

                                //   echo $colors ;

                                $i++;
                            }

                            echo '<div class="cpicker-wrapper selectevent">';

                            echo $colors;

                            echo '</div>';

                            ?>

                        </div>

                        <div class="form-group col-md-12">

                            <label for="exampleInputEmail1"><?php echo $this->lang->line('event') ?><?php echo $this->lang->line('type') ?></label>

                            <label class="radio-inline">



                                <input type="radio" name="eventtype" value="public" id="public"><?php echo $this->lang->line('public') ?>

                            </label>

                            <label class="radio-inline">

                                <input type="radio" name="eventtype" value="private" id="private"><?php echo $this->lang->line('private') ?>

                            </label>

                            <label class="radio-inline">


                                <input type="radio" name="eventtype" value="sameforall" id="public"><?php echo $this->lang->line('all') ?> <?php echo $role ?>

                            </label>

                            <label class="radio-inline">

                                <input type="radio" name="eventtype" value="protected" id="public"><?php echo $this->lang->line('protected') ?>

                            </label>

                        </div>



                        <div class="col-xs-11 col-sm-11 col-md-11 col-lg-11">



                            <input type="submit" class="btn btn-primary submit_update pull-right" value="<?php echo $this->lang->line('save'); ?>">

                        </div>

                        <div class="col-xs-1 col-sm-1 col-md-1 col-lg-1">

                            <?php if ($this->rbac->hasPrivilege('calendar_to_do_list', 'can_delete')) { ?>

                                <input type="button" id="delete_event" class="btn btn-primary submit_delete pull-right" value="<?php echo $this->lang->line('delete'); ?>">

                            <?php } ?>

                        </div>

                    </form>

                </div>



            </div>

        </div>

    </div>

</div>

<?php
$ai_admin = $this->session->userdata('admin');
$ai_roles = (isset($ai_admin['roles']) && is_array($ai_admin['roles'])) ? array_keys($ai_admin['roles']) : array(isset($ai_admin['role']) ? $ai_admin['role'] : '');
$ai_allowed = false;
foreach ($ai_roles as $ai_role) {
    $ai_role = strtolower(trim((string) $ai_role));
    if (in_array($ai_role, array('admin', 'super admin', 'superadmin'), true)) { $ai_allowed = true; break; }
}
// Keep the dashboard available if the optional AI widget files have not yet been uploaded.
$ai_widget_view = APPPATH . 'views/partials/ai_widget.php';
$ai_widget_exists = is_file($ai_widget_view);
$ai_widget_debug = isset($_GET['ai_widget_debug']) && (string) $_GET['ai_widget_debug'] === '1';
$ai_widget_debug_roles = implode(', ', array_map('strval', $ai_roles));
if ($ai_widget_debug) {
    log_message('error', 'AI widget debug: allowed=' . ($ai_allowed ? 'yes' : 'no') . '; file_exists=' . ($ai_widget_exists ? 'yes' : 'no') . '; roles=' . $ai_widget_debug_roles . '; path=' . $ai_widget_view);
    echo '<div style="position:fixed;right:20px;bottom:20px;z-index:100000;max-width:440px;padding:14px 16px;background:#fff8e1;border:2px solid #d99b00;border-radius:8px;color:#5d4300;font:13px/1.5 Arial,sans-serif;box-shadow:0 4px 18px rgba(0,0,0,.2)">';
    echo '<strong>AI widget debug</strong><br>Allowed role: ' . ($ai_allowed ? 'yes' : 'no') . '<br>Partial exists: ' . ($ai_widget_exists ? 'yes' : 'no') . '<br>Roles: ' . htmlspecialchars($ai_widget_debug_roles, ENT_QUOTES, 'UTF-8') . '<br>Expected file: ' . htmlspecialchars($ai_widget_view, ENT_QUOTES, 'UTF-8') . '<br>Browser console: check messages beginning with <code>[AI Widget]</code>.</div>';
}
if ($ai_allowed && $ai_widget_exists) { $this->load->view('partials/ai_widget'); }
?>

<script>
    $(function () {
        var chartMonths = <?php echo json_encode($chart_months); ?>;
        var chartIncome = <?php echo json_encode($chart_income); ?>;
        var chartExpenses = <?php echo json_encode($chart_expenses); ?>;
        var chartFees = <?php echo json_encode($chart_fees); ?>;
        var classRows = <?php echo json_encode($chart_classes); ?>;
        var staffDays = <?php echo json_encode($chart_staff_days); ?>;
        var staffPercent = <?php echo json_encode($chart_staff_percent); ?>;
        function renderDashboardCharts() {
            if (typeof Chart === 'undefined' || !/^4\./.test(Chart.version || '')) { return; }
            var grid = { color: 'rgba(100,116,139,.14)', drawBorder: false };
            var money = function (value) { return Number(value || 0).toLocaleString(); };
            var tooltip = { callbacks: { label: function (context) { return ' ' + context.dataset.label + ': ' + money(context.parsed.y); } } };
            var common = { animation: false, color: '#59646a', font: { family: "'Segoe UI', Arial, sans-serif" }, responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, plugins: { legend: { display: false }, tooltip: tooltip } };
            var lineScale = { x: { grid: { display: false } }, y: { beginAtZero: true, grid: grid, ticks: { callback: money } } };
            var lineConfig = function (labels, datasets, scales) { return { type: 'line', data: { labels: labels, datasets: datasets }, options: $.extend(true, {}, common, { scales: scales || lineScale, elements: { line: { tension: .15, borderWidth: 2 }, point: { radius: 2, hoverRadius: 4, borderWidth: 2 } } }) }; };
            var barConfig = function (labels, datasets, scales) { return { type: 'bar', data: { labels: labels, datasets: datasets }, options: $.extend(true, {}, common, { scales: scales || { x: { grid: { display: false } }, y: { beginAtZero: true, grid: grid, ticks: { callback: money } } }, datasets: { bar: { borderRadius: 2, borderSkipped: false, maxBarThickness: 22 } } }) }; };
            function makeChart(id, config) { var canvas = document.getElementById(id); if (canvas) { new Chart(canvas, config); } }
            var lineData = function (label, color, fill, values) { return { label: label, data: values, borderColor: color, backgroundColor: fill, fill: true, pointBackgroundColor: color, pointBorderColor: '#fff' }; };
            makeChart('dashboardMonthlyComparison', lineConfig(chartMonths, [
                lineData('Income', '#64748b', 'rgba(100,116,139,.03)', chartIncome),
                lineData('Expense', '#b36d40', 'rgba(179,109,64,.02)', chartExpenses),
                lineData('Fees', '#17684f', 'rgba(23,104,79,.07)', chartFees)
            ]));
            makeChart('dashboardFeesExpenses', barConfig(chartMonths, [
                { label: 'Fees Collected', data: chartFees, backgroundColor: '#17684f', borderRadius: 2, borderSkipped: false },
                { label: 'Expenses', data: chartExpenses, backgroundColor: '#b36d40', borderRadius: 2, borderSkipped: false }
            ]));
            var classLabels = [], classPresent = [], classLate = [], classAbsent = [];
            $.each(classRows, function (_, row) { classLabels.push(row.class_name); classPresent.push(parseInt(row.present, 10) || 0); classLate.push(parseInt(row.late, 10) || 0); classAbsent.push(parseInt(row.absent, 10) || 0); });
            makeChart('dashboardStudentAttendance', barConfig(classLabels, [
                { label: 'Present', data: classPresent, backgroundColor: '#17684f', stack: 'attendance' },
                { label: 'Late', data: classLate, backgroundColor: '#a8792f', stack: 'attendance' },
                { label: 'Absent', data: classAbsent, backgroundColor: '#b55650', stack: 'attendance' }
            ], { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true, grid: grid, ticks: { precision: 0 } } }));
            makeChart('dashboardTeacherAttendance', lineConfig(staffDays, [lineData('Present %', '#17684f', 'rgba(23,104,79,.05)', staffPercent)], { x: { grid: { display: false } }, y: { min: 0, max: 100, grid: grid, ticks: { callback: function (value) { return value + '%'; } } } }));
        }
        if (typeof Chart !== 'undefined' && /^4\./.test(Chart.version || '')) { renderDashboardCharts(); }
        else { $.getScript('<?php echo base_url(); ?>backend/plugins/chartjs/Chart.dashboard.min.js', renderDashboardCharts); }
    });
</script>

<script>
    $(function () {
        $(document).on('click', '.close_notice', function () {
            var data = $(this).data();

            $.ajax({
                type: "POST",
                url: base_url + "admin/notification/read",
                data: {
                    notice: data.noticeid
                },
                dataType: "json",
                success: function (response) {
                    if (response.status === "fail") {
                        errorMsg(response.msg);
                    } else {
                        successMsg(response.msg);
                    }
                }
            });
        });


    });
</script>
