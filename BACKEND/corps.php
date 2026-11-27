     <!-- /.row -->
     <!-- Main row -->
     <div class="row">

         <!-- Left col -->
         <section class="col-lg-7 connectedSortable">
             <!-- Custom tabs (Charts with tabs)-->
             <div class="card">
                 <div class="card-header">
                     <h3 class="card-title">
                         <font face="candara" FONT size="4" style="color:#03224c;font-weight:bold"><i
                                 class="fas fa-chart-pie mr-1"></i>
                             VARIATIONS DES
                             DEMANDES DES AUTORISATIONS EN <?php echo $date=date('Y' );?></font>
                     </h3>
                     <div class="card-tools">
                         <ul class="nav nav-pills ml-auto">
                             <li class="nav-item">
                                 <a class="nav-link active" href="#revenue-chart" data-toggle="tab">Courbe</a>
                             </li>
                             <li class="nav-item">
                                 <a class="nav-link" href="#sales-chart" data-toggle="tab">Circulaire</a>
                             </li>
                         </ul>
                     </div>
                 </div><!-- /.card-header -->
                 <div class="card-body">
                     <div class="tab-content p-0">
                         <!-- Morris chart - Sales -->
                         <div class="chart tab-pane active" id="revenue-chart"
                             style="position: relative; height: 300px;">
                             <canvas id="revenue-chart-canvas" height="300" style="height: 300px;"></canvas>
                         </div>
                         <div class="chart tab-pane" id="sales-chart" style="position: relative; height: 300px;">
                             <canvas id="sales-chart-canvas" height="300" style="height: 300px;"></canvas>
                         </div>
                     </div>
                 </div><!-- /.card-body -->
             </div>
             <!-- /.card -->


             <!-- TO DO List -->
             <div class="card">
                 <div class="card-header">
                     <h3 class="card-title">
                         <font face="candara" FONT size="4" style="color:#03224c;font-weight:bold"> <i
                                 class="ion ion-clipboard mr-1"></i>
                             ETAT DES DEMANDES DES AUTORISATIONS DU

                             <strong class="#2060a6">
                                 <?php                                                 
                          
                          $date = date("d-m-Y");
                          $heure = date("H:i", strtotime('now -1 Hour '));
                          //Print("Nous sommes le $date et il est $heure");
                          
                          
                          
                          
                          //Voici les deux tableaux des jours et des mois traduits en français
                              $nom_jour_fr = array("Dimanche", "Lundi", "Mardi", "Mercredi", "Jeudi", "Vendredi", "Samedi");

                              $mois_fr = Array("", "Janvier", "Février", "Mars", "Avril", "Mai", "Juin", "Juillet", "Aout", 
                                  "Septembre", "Octobre", "Novembre", "Decembre");
                              
                              // on extrait la date du jour
                          list($nom_jour, $jour, $mois, $annee) = explode('/', date("w/d/n/Y"));
                              
                                                    echo $nom_jour_fr[$nom_jour].' '.$jour.' '.$mois_fr[$mois].' '.$annee;      Print("    |          $heure");
                          
                  
                          ?>
                     </h3>

                     <div class="card-tools">
                         <ul class="pagination pagination-sm">
                             <li class="page-item"><a href="#" class="page-link">&laquo;</a></li>
                             <li class="page-item"><a href="#" class="page-link">1</a></li>
                             <li class="page-item"><a href="#" class="page-link">2</a></li>
                             <li class="page-item"><a href="#" class="page-link">3</a></li>
                             <li class="page-item"><a href="#" class="page-link">&raquo;</a></li>
                         </ul>
                     </div>
                 </div>
                 <!-- /.card-header -->
                 <div class="card-body">
                     <ul class="todo-list" data-widget="todo-list">
                         <li>
                             <!-- drag handle -->
                             <span class="handle">
                                 <i class="fas fa-ellipsis-v"></i>
                                 <i class="fas fa-ellipsis-v"></i>
                             </span>
                             <!-- checkbox -->
                             <div class="icheck-primary d-inline ml-2">
                                 <input type="checkbox" value="" name="todo1" id="todoCheck1">
                                 <label for="todoCheck1"></label>
                             </div>
                             <!-- todo text -->
                             <span class="text">APOSA</span>
                             <!-- Emphasis label -->
                             <small class="badge badge-danger"><i class="far fa-clock"></i> 2
                                 mins</small>
                             <!-- General tools such as edit or delete-->
                             <div class="tools">
                                 <i class="fas fa-edit"></i>
                                 <i class="fas fa-trash-o"></i>
                             </div>
                         </li>

                         <li>
                             <span class="handle">
                                 <i class="fas fa-ellipsis-v"></i>
                                 <i class="fas fa-ellipsis-v"></i>
                             </span>
                             <div class="icheck-primary d-inline ml-2">
                                 <input type="checkbox" value="" name="todo3" id="todoCheck3">
                                 <label for="todoCheck3"></label>
                             </div>
                             <span class="text">APO-SU</span>
                             <small class="badge badge-warning"><i class="far fa-clock"></i> 1
                                 day</small>
                             <div class="tools">
                                 <i class="fas fa-edit"></i>
                                 <i class="fas fa-trash-o"></i>
                             </div>
                         </li>
                         <li>
                             <span class="handle">
                                 <i class="fas fa-ellipsis-v"></i>
                                 <i class="fas fa-ellipsis-v"></i>
                             </span>
                             <div class="icheck-primary d-inline ml-2">
                                 <input type="checkbox" value="" name="todo4" id="todoCheck4">
                                 <label for="todoCheck4"></label>
                             </div>
                             <span class="text">AVX</span>
                             <small class="badge badge-success"><i class="far fa-clock"></i> 3
                                 days</small>
                             <div class="tools">
                                 <i class="fas fa-edit"></i>
                                 <i class="fas fa-trash-o"></i>
                             </div>
                         </li>
                         <li>
                             <span class="handle">
                                 <i class="fas fa-ellipsis-v"></i>
                                 <i class="fas fa-ellipsis-v"></i>
                             </span>
                             <div class="icheck-primary d-inline ml-2">
                                 <input type="checkbox" value="" name="todo5" id="todoCheck5">
                                 <label for="todoCheck5"></label>
                             </div>
                             <span class="text">APE-SU</span>
                             <small class="badge badge-primary"><i class="far fa-clock"></i> 10
                             </small>
                             <div class="tools">
                                 <i class="fas fa-edit"></i>
                                 <i class="fas fa-trash-o"></i>
                             </div>
                         </li>
                         <li>
                             <span class="handle">
                                 <i class="fas fa-ellipsis-v"></i>
                                 <i class="fas fa-ellipsis-v"></i>
                             </span>
                             <div class="icheck-primary d-inline ml-2">
                                 <input type="checkbox" value="" name="todo6" id="todoCheck6">
                                 <label for="todoCheck6"></label>
                             </div>
                             <span class="text">AFA</span>
                             <small class="badge badge-secondary"><i class="far fa-clock"></i> 1
                             </small>
                             <div class="tools">
                                 <i class="fas fa-edit"></i>
                                 <i class="fas fa-trash-o"></i>
                             </div>
                         </li>
                     </ul>
                 </div>

             </div>
             <!-- /.card -->
         </section>


         <!-- /.Left col -->
         <!-- right col (We are only adding the ID to make the widgets sortable)-->
         <section class="col-lg-1000 connectedSortable">

             <!-- Map card -->
             <div class="card bg-gradient-primary">
                 <div class="card-header border-0">
                     <h3 class="card-title">
                         <font face="candara" FONT size="4" style="color:white;font-weight:bold"> <i
                                 class="fas fa-map-marker-alt mr-1"></i>
                             SYNTHESES DES AUTORISATION DEMANDES LES PLUS SOLLICITEES</FONT>
                     </h3>

                     <!-- /.card-tools -->
                 </div>

                 <!-- /.card-body-->
                 <div class="card-footer bg-transparent">
                     <div class="row">
                         <div class="col-4 text-center">774
                             <div id="sparkline-1"></div>
                             <div class="text-white">APOSA</div>
                         </div>
                         <!-- ./col -->
                         <div class="col-4 text-center">41
                             <div id="sparkline-2"></div>
                             <div class="text-white">AVX</div>
                         </div>
                         <!-- ./col -->
                         <div class="col-4 text-center">85
                             <div id="sparkline-3"></div>
                             <div class="text-white">AFA</div>
                         </div>
                         <!-- ./col -->
                     </div>
                     <!-- /.row -->
                 </div>
             </div>
             <!-- /.card -->

             <!-- solid sales graph -->
             <div class="card bg-gradient-info">
                 <div class="card-header border-0">
                     <h3 class="card-title">
                         <font face="candara" FONT size="4" style="color:white;font-weight:bold"><i
                                 class="fas fa-th mr-1"></i>
                             FREQUENCES DES DEMANDES</font>
                     </h3>

                     <div class="card-tools">
                         <button type="button" class="btn bg-info btn-sm" data-card-widget="collapse">
                             <i class="fas fa-minus"></i>
                         </button>
                         <button type="button" class="btn bg-info btn-sm" data-card-widget="remove">
                             <i class="fas fa-times"></i>
                         </button>
                     </div>
                 </div>
                 <div class="card-body">
                     <canvas class="chart" id="line-chart"
                         style="min-height: 250px; height: 250px; max-height: 250px; max-width: 100%;"></canvas>
                 </div>
                 <!-- /.card-body -->
                 <div class="card-footer bg-transparent">
                     <div class="row">
                         <div class="col-4 text-center">
                             <input type="text" class="knob" data-readonly="true" value="20" data-width="60"
                                 data-height="60" data-fgColor="#39CCCC">

                             <div class="text-white">Nombres Operateurs</div>
                         </div>
                         <!-- ./col -->
                         <div class="col-4 text-center">
                             <input type="text" class="knob" data-readonly="true" value="50" data-width="60"
                                 data-height="60" data-fgColor="#39CCCC">

                             <div class="text-white">Nombres Aéronèfs</div>
                         </div>
                         <!-- ./col -->
                         <div class="col-4 text-center">
                             <input type="text" class="knob" data-readonly="true" value="30" data-width="60"
                                 data-height="60" data-fgColor="#39CCCC">

                             <div class="text-white">Nombres Pilotes</div>
                         </div>
                         <!-- ./col -->
                     </div>
                     <!-- /.row -->
                 </div>
                 <!-- /.card-footer -->
             </div>
             <!-- /.card -->

             <!-- Calendar -->
             <div class="card bg-gradient-success">
                 <div class="card-header border-0">

                     <h3 class="card-title">
                         <font face="candara" FONT size="4" style="color:white;font-weight:bold"> <i
                                 class="far fa-calendar-alt"></i>
                             CALENDRIER <?php echo $date=date('Y' );?></font>
                     </h3>
                     <!-- tools card -->
                     <div class="card-tools">
                         <!-- button with a dropdown -->
                         <div class="btn-group">


                         </div>
                         <button type="button" class="btn btn-success btn-sm" data-card-widget="collapse">
                             <i class="fas fa-minus"></i>
                         </button>
                         <button type="button" class="btn btn-success btn-sm" data-card-widget="remove">
                             <i class="fas fa-times"></i>
                         </button>
                     </div>
                     <!-- /. tools -->
                 </div>
                 <!-- /.card-header -->
                 <div class="card-body pt-0">
                     <!--The calendar -->
                     <div id="calendar" style="width: 100%"></div>
                 </div>
                 <!-- /.card-body -->
             </div>
             <!-- /.card -->
         </section>
         <!-- right col -->
     </div>
     <!-- /.row (main row) -->
     </div><!-- /.container-fluid -->
     </section>
     <!-- /.content -->
     </div>