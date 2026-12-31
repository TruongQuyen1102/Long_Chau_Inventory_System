            </div> <!-- Close container-fluid -->
        </main> <!-- Close content-wrapper -->
        
        <!-- Standard Footer -->
        <footer class="py-2 mt-auto text-center border-top bg-white" style="margin-left: var(--sidebar-width); font-size: 0.75rem; color: #8898aa;">
            <div class="container-fluid">
                &copy; <?php echo date('Y'); ?> FPT Long Châu. Hệ thống Quản trị Tồn kho Nội bộ.
            </div>
        </footer>
    </div> <!-- Close main-container -->

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Custom Sidebar Toggle Script -->
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            const toggleBtn = document.getElementById("sidebarToggle");
            const sidebar = document.getElementById("sidebar");
            
            if (toggleBtn && sidebar) {
                toggleBtn.addEventListener("click", function(e) {
                    e.stopPropagation();
                    sidebar.classList.toggle("active");
                });
                
                // Đóng sidebar khi click ra ngoài trên thiết bị di động
                document.addEventListener("click", function(e) {
                    if (window.innerWidth < 992) {
                        if (!sidebar.contains(e.target) && e.target !== toggleBtn && !toggleBtn.contains(e.target)) {
                            sidebar.classList.remove("active");
                        }
                    }
                });
            }
        });
    </script>
</body>
</html>
