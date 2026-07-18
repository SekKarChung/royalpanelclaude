<?php include "header.php"; ?>

<div class="container-fluid">
    <?php if (isset($success) && $success): ?>
        <div class="alert alert-success alert-dismissible" role="alert">
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <?php echo htmlspecialchars($successText, ENT_QUOTES, "UTF-8"); ?>
        </div>
    <?php endif; ?>

    <?php if (isset($error) && $error): ?>
        <div class="alert alert-danger alert-dismissible" role="alert">
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            <?php echo htmlspecialchars($errorText, ENT_QUOTES, "UTF-8"); ?>
        </div>
    <?php endif; ?>

    <div style="margin-bottom: 20px; display: flex; gap: 8px;">
        <a href="/admin/payments/online" class="btn btn-outline-primary">Online Payments</a>
        <a href="/admin/payments/bank" class="btn btn-outline-primary">Bank Payments</a>
        <a href="/admin/payments/referral" class="btn btn-primary">Referral Payouts</a>
    </div>

    <div class="panel panel-default">
        <div class="panel-heading">Referral Payout Requests</div>
        <div class="panel-body">
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>User</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Details</th>
                            <th>Requested At</th>
                            <th>Paid At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($payoutsList)): ?>
                            <?php foreach ($payoutsList as $payout): ?>
                                <tr>
                                    <td><?php echo $payout["id"]; ?></td>
                                    <td><?php echo htmlspecialchars($payout["username"]); ?></td>
                                    <td><?php echo number_format($payout["amount"], 2); ?></td>
                                    <td>
                                        <?php if ($payout["status"] == 'pending'): ?>
                                            <span class="label label-warning">Pending</span>
                                        <?php elseif ($payout["status"] == 'completed'): ?>
                                            <span class="label label-success">Completed</span>
                                        <?php else: ?>
                                            <span class="label label-danger">Rejected</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($payout["payment_details"] ?? ''); ?></td>
                                    <td><?php echo $payout["created_at"]; ?></td>
                                    <td><?php echo $payout["paid_at"] ?: '-'; ?></td>
                                    <td>
                                        <?php if ($payout["status"] == 'pending'): ?>
                                            <form method="post" action="/admin/payments/referral/approve" style="display:inline;" onsubmit="return confirm('Approve this request and deduct funds from client account?');">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="id" value="<?php echo $payout["id"]; ?>">
                                                <button type="submit" class="btn btn-success btn-xs">Approve</button>
                                            </form>
                                            <form method="post" action="/admin/payments/referral/reject" style="display:inline;" onsubmit="return confirm('Reject this request?');">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="id" value="<?php echo $payout["id"]; ?>">
                                                <button type="submit" class="btn btn-danger btn-xs">Reject</button>
                                            </form>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center">No payout requests found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include "footer.php"; ?>
