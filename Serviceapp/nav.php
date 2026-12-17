
<!-- Navigation bar component included in multiple pages -->
<!-- this is the code that displays the navigation bar -->
<nav class="navbar navbar-light navbar-expand-md py-3 fixed-top" style="background: var(--bs-gray-100);">
    <div class="container">
        <button data-bs-toggle="collapse" class="navbar-toggler" data-bs-target="#navcol-3">
            <span class="visually-hidden">Toggle navigation</span>
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navcol-3">
            <ul class="navbar-nav mx-auto">
                <li class="nav-item"><a class="nav-link" href="home.php" style="font-weight: bold;">HOME</a></li>
                <li class="nav-item"><a class="nav-link" href="service_log.php" style="font-weight: bold;">SERVICE LOG</a></li>
                <li class="nav-item dropdown">
                    <a class="dropdown-toggle nav-link" aria-expanded="false" data-bs-toggle="dropdown" href="#" style="font-weight: bold;">MORE</a>
                    <div class="dropdown-menu">
                        <a class="dropdown-item" href="addTruck.php">Add Truck</a>
                        <a class="dropdown-item" href="import.php">Import Excel</a>
                        <a class="dropdown-item" href="addUser.php">Add User</a>
                        <a class="dropdown-item" href="users.php">Manage Users</a>
                        <a class="dropdown-item" href="profile.php">Profile</a>
                    </div>
                </li>
            </ul>
            <a href="logout.php" class="btn btn-primary" style="background: #f05757;border-style: none;">Logout</a>
        </div>
    </div>
</nav>
